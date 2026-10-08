<x-admin.shell title="Certificate signatures" eyebrow="Settings" max-width="max-w-3xl">
    @if (session('status'))
        <p role="status" class="mb-4 text-sm text-cream">{{ session('status') }}</p>
    @endif
    <form method="POST" action="{{ route('admin.certificate-signatures.update') }}" enctype="multipart/form-data" class="flex flex-col gap-6">
        @csrf
        @method('PUT')
        @foreach (['president' => 'Président National / National President', 'secretary' => 'Secrétaire Général / General Secretary'] as $role => $label)
            <fieldset class="flex flex-col gap-3 rounded-adm border border-hairline bg-surface px-5 py-6">
                <legend class="px-1 text-sm font-semibold text-cream">{{ $label }}</legend>
                <p class="text-sm">{{ $present[$role] ? 'A signature image is on file.' : 'No image on file — certificates print a blank signing line.' }}</p>
                <label class="text-sm" for="sig-{{ $role }}">Transparent PNG (max 1 MB)</label>
                <input id="sig-{{ $role }}" type="file" name="{{ $role }}" accept="image/png">
                @error($role)<p class="text-sm text-red-400">{{ $message }}</p>@enderror
                @if ($present[$role])
                    <label class="text-sm"><input type="checkbox" name="remove[]" value="{{ $role }}"> Remove the current image</label>
                @endif
            </fieldset>
        @endforeach
        <div><button type="submit" class="rounded-adm border border-hairline px-4 py-2 text-sm font-semibold">Save signatures</button></div>
    </form>
</x-admin.shell>
