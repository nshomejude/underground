<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Translation audit.
 *  1. Keys used via __('file.key') / @lang / trans() / trans_choice() that are missing in a locale.
 *  2. Keys present in one locale's lang/<locale>/<file>.php but not the other.
 *  3. Hard-coded English text in Blade views (text nodes and common attributes).
 *
 *   php artisan lang:missing                 # full report
 *   php artisan lang:missing --path=admin    # only views under resources/views/admin
 *   php artisan lang:missing --keys          # skip the hard-coded scan
 *   php artisan lang:missing --strict        # exit 1 if any missing key is found (CI)
 */
class LangMissing extends Command
{
    protected $signature = 'lang:missing
        {--path= : Limit the Blade scan to resources/views/<path>}
        {--keys : Only report missing keys}
        {--limit=0 : Max hard-coded strings to print per file (0 = all)}
        {--strict : Exit with code 1 when a key is missing}';

    protected $description = 'List hard-coded English strings in Blade views and missing translation keys per locale';

    public function handle(): int
    {
        $locales = (array) config('app.supported_locales', ['fr', 'en']);
        $root = resource_path('views'.($this->option('path') ? '/'.trim((string) $this->option('path'), '/') : ''));
        $files = File::isDirectory($root) ? collect(File::allFiles($root))->filter(fn (SplFileInfo $f) => str_ends_with($f->getFilename(), '.blade.php')) : collect();

        // Keys built at runtime (e.g. __('shell.nav.'.$key)) only show their prefix: skip them.
        $missing = array_filter(array_map(
            fn (array $keys): array => array_filter($keys, fn (string $where, string $key): bool => ! str_ends_with($key, '.'), ARRAY_FILTER_USE_BOTH),
            $this->missingKeys($files->all(), $locales),
        ));
        // Groups whose English deliberately falls back to source labels (config/lang-check.php) are not drift.
        $fallback = (array) config('lang-check.english_fallback_groups', []);
        $drift = array_values(array_filter(
            $this->localeDrift($locales),
            fn (string $line): bool => ! collect($fallback)->contains(fn (string $g): bool => str_starts_with($line, $g.'.')),
        ));

        $this->components->info('Missing translation keys');
        if ($missing === []) {
            $this->line('  none');
        }
        foreach ($missing as $locale => $keys) {
            $this->line("  <comment>[{$locale}]</comment> ".count($keys).' missing');
            foreach ($keys as $key => $where) {
                $this->line("    {$key}  <fg=gray>{$where}</>");
            }
        }

        $this->components->info('Keys present in one locale only');
        if ($drift === []) {
            $this->line('  none');
        }
        foreach ($drift as $line) {
            $this->line('  '.$line);
        }

        $hardCoded = 0;
        if (! $this->option('keys')) {
            $this->components->info('Hard-coded strings in Blade views');
            $limit = (int) $this->option('limit');
            foreach ($files as $file) {
                $found = $this->hardCodedStrings($file->getContents());
                if ($found === []) {
                    continue;
                }
                $hardCoded += count($found);
                $this->line('  <comment>'.str_replace('\\', '/', $file->getRelativePathname()).'</comment> ('.count($found).')');
                foreach ($limit > 0 ? array_slice($found, 0, $limit) : $found as [$line, $text]) {
                    $this->line("    {$line}: {$text}");
                }
            }
        }

        $total = array_sum(array_map('count', $missing));
        $this->newLine();
        $this->line("Summary: {$total} missing key(s), ".count($drift)." locale drift(s), {$hardCoded} hard-coded string(s).");

        return $this->option('strict') && ($total > 0 || $drift !== []) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  list<SplFileInfo>  $files
     * @return array<string, array<string, string>>
     */
    private function missingKeys(array $files, array $locales): array
    {
        $used = [];
        $sources = array_merge($files, $this->phpSources());
        foreach ($sources as $file) {
            $contents = $file->getContents();
            if (! preg_match_all('/(?:__|trans|trans_choice|@lang|@choice)\(\s*([\'"])([a-z0-9_\-]+\.[A-Za-z0-9_.\-]+)\1/', $contents, $m)) {
                continue;
            }
            foreach ($m[2] as $key) {
                $used[$key] ??= str_replace('\\', '/', $file->getRelativePathname());
            }
        }

        $out = [];
        foreach ($locales as $locale) {
            foreach ($used as $key => $where) {
                [$group] = explode('.', $key, 2);
                // Only audit groups the app owns (lang/<locale>/<group>.php in either locale).
                if (! $this->groupExistsAnywhere($group, $locales)) {
                    continue;
                }
                if (! trans()->hasForLocale($key, $locale)) {
                    $out[$locale][$key] = $where;
                }
            }
            if (isset($out[$locale])) {
                ksort($out[$locale]);
            }
        }

        return $out;
    }

    /** @return list<SplFileInfo> */
    private function phpSources(): array
    {
        $files = [];
        foreach ([app_path(), base_path('src')] as $dir) {
            if (File::isDirectory($dir)) {
                foreach (File::allFiles($dir) as $file) {
                    if ($file->getExtension() === 'php') {
                        $files[] = $file;
                    }
                }
            }
        }

        return $files;
    }

    private function groupExistsAnywhere(string $group, array $locales): bool
    {
        foreach ($locales as $locale) {
            if (File::exists(lang_path("{$locale}/{$group}.php"))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function localeDrift(array $locales): array
    {
        $groups = [];
        foreach ($locales as $locale) {
            foreach (File::glob(lang_path("{$locale}/*.php")) as $path) {
                $groups[basename($path, '.php')] = true;
            }
        }

        $out = [];
        foreach (array_keys($groups) as $group) {
            $keys = [];
            foreach ($locales as $locale) {
                $path = lang_path("{$locale}/{$group}.php");
                $keys[$locale] = File::exists($path) ? array_keys(Arr::dot((array) require $path)) : null;
            }
            // Framework files (validation, auth…) exist only in fr; English comes from the framework.
            if (in_array(null, $keys, true) && in_array($group, ['validation', 'auth', 'pagination', 'passwords'], true)) {
                continue;
            }
            foreach ($locales as $a) {
                foreach ($locales as $b) {
                    if ($a === $b) {
                        continue;
                    }
                    if ($keys[$a] === null) {
                        $out[] = "lang/{$b}/{$group}.php has no lang/{$a}/{$group}.php counterpart";

                        continue 3;
                    }
                    foreach (array_diff($keys[$a], $keys[$b] ?? []) as $key) {
                        $out[] = "{$group}.{$key} in [{$a}] but not [{$b}]";
                    }
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Heuristic: visible text nodes and title/placeholder/aria-label/alt attributes
     * containing at least two letters that are not inside Blade echo/directive syntax.
     *
     * @return list<array{0:int,1:string}>
     */
    private function hardCodedStrings(string $contents): array
    {
        // Strip comments, PHP blocks, scripts and styles while keeping line numbers.
        $blank = fn (array $m): string => preg_replace('/[^\n]/', ' ', $m[0]);
        $src = preg_replace_callback('/\{\{--.*?--\}\}/s', $blank, $contents);
        $src = preg_replace_callback('/@php\b.*?@endphp/s', $blank, $src);
        $src = preg_replace_callback('/<(script|style|svg)\b.*?<\/\1>/is', $blank, $src);
        $src = preg_replace_callback('/<!--.*?-->/s', $blank, $src);
        $src = preg_replace_callback('/\{\{.*?\}\}|\{!!.*?!!\}/s', $blank, $src);
        $src = preg_replace_callback('/@[a-zA-Z]+\s*(\((?:[^()]|(?1))*\))?/', $blank, $src);

        $found = [];
        // Attributes worth translating (tags may span lines).
        if (preg_match_all('/(?<![:\w-])(?:title|placeholder|aria-label|alt|label)="([^"]*[A-Za-z]{2,}[^"]*)"/', $src, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[1] as [$text, $offset]) {
                $found[] = [substr_count($src, "\n", 0, $offset) + 1, trim($text)];
            }
        }
        // Replace whole tags (including multi-line ones) by separators, keeping line numbers.
        $textOnly = preg_replace_callback('/<[^>]*>/s', fn (array $t): string => "\0".str_repeat("\n", substr_count($t[0], "\n"))."\0", $src);
        foreach (explode("\n", (string) $textOnly) as $i => $line) {
            foreach (explode("\0", $line) as $chunk) {
                $chunk = trim(html_entity_decode($chunk));
                if ($chunk === '' || ! preg_match('/[A-Za-z]{2,}/', $chunk) || preg_match('/^[\s\W\d]*$/u', $chunk)) {
                    continue;
                }
                // Skip leftovers of tag attributes spanning lines and obvious code.
                if (preg_match('/^[\w:\-.]+=|[{};$]|=>|^\w+\(/', $chunk) || str_contains($chunk, '="')) {
                    continue;
                }
                $found[] = [$i + 1, mb_strimwidth($chunk, 0, 100, '…')];
            }
        }

        return $found;
    }
}
