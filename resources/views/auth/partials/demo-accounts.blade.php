{{-- DEV ONLY: one-click demo login panel. Rendered only when DemoLoginController::allowed() (local + DEMO_LOGIN + loopback). --}}
@php($demoAllowed = \App\Http\Controllers\Dev\DemoLoginController::allowed(request()) && \Illuminate\Support\Facades\Route::has('demo.login'))
@if ($demoAllowed)
    @php($demoAccounts = \App\Http\Controllers\Dev\DemoLoginController::accounts())
    <section class="fx-demo" aria-labelledby="fx-demo-title">
        <style>
            .fx-demo { max-width: 72rem; margin: 0 auto 4rem; padding: 0 1rem; }
            .fx-demo__box { border: 2px dashed var(--fx-core-brand-palette-primary-gold, #CD911A); border-radius: 12px; background: var(--fx-core-brand-palette-warm-ivory, #FBF8EE); padding: 1.5rem; }
            .fx-demo__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: .5rem; margin-bottom: 1rem; }
            .fx-demo__title { font-family: "Source Serif 4", Georgia, serif; font-size: 1.35rem; font-weight: 700; color: var(--fx-core-brand-palette-primary-green, #003726); margin: 0; }
            .fx-demo__note { font-size: .8rem; color: #8a5a00; background: #fff4d6; border-radius: 999px; padding: .2rem .7rem; }
            .fx-demo__grid { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); }
            .fx-demo__btn { width: 100%; text-align: left; display: flex; gap: .75rem; align-items: flex-start; cursor: pointer; border: 1px solid #E4E6E2; border-radius: 10px; background: #fff; padding: .85rem 1rem; transition: border-color .15s, box-shadow .15s; font: inherit; color: #1A1F1D; }
            .fx-demo__btn:hover, .fx-demo__btn:focus-visible { border-color: var(--fx-core-brand-palette-primary-green, #003726); box-shadow: 0 2px 10px rgba(0,55,38,.12); outline: none; }
            .fx-demo__icon { flex: none; width: 2.25rem; height: 2.25rem; border-radius: 8px; display: grid; place-items: center; background: var(--fx-core-brand-palette-primary-green, #003726); color: #EEB337; }
            .fx-demo__icon svg { width: 1.15rem; height: 1.15rem; }
            .fx-demo__label { display: block; font-weight: 700; color: var(--fx-core-brand-palette-primary-green, #003726); }
            .fx-demo__desc { display: block; font-size: .82rem; color: #535740; margin-top: .15rem; }
            .fx-demo__email { display: block; font-size: .75rem; color: #7a7f78; margin-top: .3rem; font-family: ui-monospace, monospace; }
        </style>
        <div class="fx-demo__box">
            <div class="fx-demo__head">
                <h2 id="fx-demo-title" class="fx-demo__title">Comptes de démonstration · Demo accounts</h2>
                <span class="fx-demo__note">Local development only — one click signs you in</span>
            </div>
            @if ($demoAccounts === [])
                <p>No demo accounts found. Run <code>php artisan db:seed --class=DemoAccountsSeeder</code> and the demo seeders.</p>
            @else
                <div class="fx-demo__grid">
                    @foreach ($demoAccounts as $email => [$label, $description, $landing, $icon])
                        <form method="POST" action="{{ route('demo.login') }}">
                            @csrf
                            <input type="hidden" name="email" value="{{ $email }}">
                            <button type="submit" class="fx-demo__btn">
                                <span class="fx-demo__icon"><x-icon :name="$icon" /></span>
                                <span>
                                    <span class="fx-demo__label">{{ $label }}</span>
                                    <span class="fx-demo__desc">{{ $description }}</span>
                                    <span class="fx-demo__email">{{ $email }}</span>
                                </span>
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endif
