<x-fx-pages.shell :title="__('pages.legal.privacy')">
    <x-fx-pages.hero
        :eyebrow="__('pages.legal.eyebrow')"
        :title="__('pages.legal.privacy')"
        :crumbs="[__('pages.legal.privacy') => null]"
    />

    <section class="fx-pages-section fx-pages-heritage">
    <div class="fx-pages-container fx-pages-narrow fx-pages-form flex flex-col gap-10">
        <p class="text-xs uppercase tracking-wide text-muted">Effective {{ $effectiveDate }}</p>

        <p class="text-base leading-relaxed text-body">
            This Privacy Policy explains what information FECAPME collects through this
            website, how we use it, and the choices you have. We collect no more than is necessary to
            evaluate and respond to a confidential inquiry or membership application.
        </p>

        <div class="flex flex-col gap-4">
            <x-section-heading>What We Collect</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                When you submit a confidential inquiry or a membership application, we collect the
                information you provide directly: your name, organisation, email address, phone
                number, country, area of interest, and the brief or supporting detail you choose to
                share. We do not use tracking cookies or third-party advertising trackers on this
                website.
            </p>
        </div>

        <div class="flex flex-col gap-4">
            <x-section-heading>How We Use It</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                Information you submit is used solely to review your inquiry or application, route it
                to the appropriate partner, and respond to you. We do not use it for marketing, and we
                do not sell it. Where a submission is flagged for partner-level triage &mdash; for
                example, a crisis situation or an undisclosed area of interest &mdash; it is handled
                with the same confidentiality as any other inquiry.
            </p>
        </div>

        <div class="flex flex-col gap-4">
            <x-section-heading>Retention</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                We retain inquiry and application records for as long as necessary to evaluate them and
                to maintain a record of the relationship should it proceed, and no longer than is
                necessary for those purposes or to meet a legal or regulatory obligation. Records tied
                to a submission that does not proceed are retained only for a limited period before
                being deleted.
            </p>
        </div>

        <div class="flex flex-col gap-4">
            <x-section-heading>Sharing</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                We do not share the information you submit with third parties, except where strictly
                necessary to operate the Services (such as hosting and infrastructure providers bound
                by confidentiality obligations), where required by law, or with your explicit consent.
                We do not sell personal information under any circumstances.
            </p>
        </div>

        <div class="flex flex-col gap-4">
            <x-section-heading>Security</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                Submissions are transmitted and stored using industry-standard safeguards, and access
                is limited to the partners and staff who need it to evaluate your inquiry or
                application. No method of transmission or storage is entirely secure, and we cannot
                guarantee absolute security.
            </p>
        </div>

        <div class="flex flex-col gap-4">
            <x-section-heading>Your Choices</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                You may request a copy of the information we hold about you, ask that it be corrected,
                or request that it be deleted, subject to any legal or regulatory obligation we may have
                to retain it. Submit any such request using the contact details below.
            </p>
        </div>

        <div class="flex flex-col gap-4 border-t border-border pt-8">
            <x-section-heading>Contact</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                Data requests and privacy questions can be directed to
                <a href="mailto:privacy@fecapme.example" class="text-gold hover:text-gold-bright">privacy@fecapme.example</a>.
            </p>
        </div>
    </div>
    </section>
</x-fx-pages.shell>
