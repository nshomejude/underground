<x-account.shell :title="__('card.my_card')" active="card">
    <section class="ac-panel ac-span" id="card" aria-labelledby="h-my-card">
        <h2 id="h-my-card">{{ __('card.my_card') }}</h2>
        <p class="ac-lead">{{ __('card.page_lead') }}</p>
        <div class="fx-card-page">
            <x-membership-card
                :variant="$variant"
                :name="$name"
                :representative="$representative"
                :representative-title="$representativeTitle"
                :tier="$tier"
                :member-id="$memberId"
                :issued-on="$issuedOn"
                :valid-through="$validThrough"
                :verify-url="$verifyUrl ?? null"
                :serial="$serial ?? null"
                :download-url="route('account.card.pdf')"
                style="max-width: 900px"
            />
        </div>
    </section>
</x-account.shell>
