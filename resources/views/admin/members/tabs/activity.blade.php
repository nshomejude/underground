@php
    $rows = $member->activity(100);
    $actors = $member->actorNames($rows);
@endphp

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.tabs.activity') }}</h2></header>
    @include('admin.members.partials.activity-table', ['rows' => $rows, 'actors' => $actors, 'compact' => false])
</section>
