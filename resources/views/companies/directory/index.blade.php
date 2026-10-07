@if ($member)
<x-account.shell :title="__('directory.eyebrow')" active="companies">
    @include('companies.directory._list')
</x-account.shell>
@else
<x-layout :title="__('directory.eyebrow')" :description="__('directory.lead')">
    @include('companies.directory._list')
</x-layout>
@endif
