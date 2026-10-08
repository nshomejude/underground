@if ($rows->isEmpty())
    <p class="fx-am-empty">{{ __('admin_member.docs.empty') }}</p>
@else
    <div class="fx-admin-tablewrap">
        <table class="fx-admin-table fx-am-table">
            <thead><tr>
                <th scope="col">{{ __('admin_member.docs.col_name') }}</th>
                <th scope="col">{{ __('admin_member.docs.col_type') }}</th>
                <th scope="col">{{ __('admin_member.docs.col_status') }}</th>
                <th scope="col">{{ __('admin_member.docs.col_uploaded') }}</th>
                @unless ($compact ?? false)<th scope="col">{{ __('admin_member.docs.col_expires') }}</th><th scope="col"><span class="sr-only">{{ __('admin_member.docs.download') }}</span></th>@endunless
            </tr></thead>
            <tbody>
                @foreach ($rows as $doc)
                    @php($ext = strtoupper(pathinfo((string) $doc->original_name, PATHINFO_EXTENSION)))
                    <tr>
                        <td><span class="fx-am-doc"><span class="fx-am-doc__icon fx-am-doc__icon--{{ strtolower($ext) === 'pdf' ? 'pdf' : 'file' }}">{{ $ext ?: 'DOC' }}</span>{{ \Illuminate\Support\Str::limit((string) $doc->original_name, 34) }}</span></td>
                        <td>{{ \Illuminate\Support\Str::headline((string) $doc->type) }}</td>
                        <td><span class="fx-am-pill fx-am-pill--{{ $doc->status === 'accepted' ? 'green' : ($doc->status === 'rejected' ? 'red' : 'gold') }}">{{ ucfirst((string) $doc->status) }}</span></td>
                        <td class="fx-am-nowrap">{{ \App\Support\Format::date($doc->created_at) }}</td>
                        @unless ($compact ?? false)
                            <td class="fx-am-nowrap">{{ $doc->expires_at ? \App\Support\Format::date($doc->expires_at) : '—' }}</td>
                            <td>@if (Route::has('admin.companies.documents.download'))<a class="fx-am-link" href="{{ route('admin.companies.documents.download', $doc->id) }}">{{ __('admin_member.docs.download') }}</a>@endif</td>
                        @endunless
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
