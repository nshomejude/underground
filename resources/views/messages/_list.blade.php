

<aside class="msg-list" id="msg-list" aria-label="Conversations" data-realtime data-user-id="{{ auth()->id() }}">
    <header class="msg-list-head">
        <h1>Messages</h1>
        <p>Private, between connected members.</p>
    </header>

    @if ($conversations->isEmpty())
        <div class="msg-empty-list">
            <x-icon name="message-square" />
            <p>No conversations yet.</p>
        </div>
    @else
        <ul class="msg-items">
            @foreach ($conversations as $c)
                @php
                    $name = \Application\Messaging\ViewModels\DisplayName::of($c->other);
                    $last = $c->lastMessage;
                @endphp
                <li>
                    <a href="{{ route('messages.show', $c->id) }}" class="msg-item @if ($activeId === $c->id) is-active @endif" @if ($activeId === $c->id) aria-current="page" @endif>
                        <span class="msg-avatar" aria-hidden="true">{{ \Application\Messaging\ViewModels\DisplayName::initials($name) }}</span>
                        <span class="msg-item-body">
                            <span class="msg-item-top">
                                <b class="msg-item-name">{{ $name }}</b>
                                @if ($last)
                                    <time class="msg-item-time" datetime="{{ $last->created_at->toIso8601String() }}" data-msg-list-time>{{ $last->created_at->isToday() ? $last->created_at->format('H:i') : $last->created_at->format('j M') }}</time>
                                @endif
                            </span>
                            <span class="msg-item-bottom">
                                <span class="msg-item-preview @if ($c->unread) is-unread @endif">
                                    @if ($last)
                                        @if ($last->sender_id === auth()->id())<i>You:</i> @endif{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $last->body), 70) }}
                                    @else
                                        Say hello. No messages yet.
                                    @endif
                                </span>
                                @if ($c->unread)
                                    <span class="msg-badge" aria-label="{{ $c->unread }} unread">{{ $c->unread > 99 ? '99+' : $c->unread }}</span>
                                @endif
                            </span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
        @if ($conversations instanceof \Illuminate\Contracts\Pagination\Paginator && $conversations->hasPages())
            <div class="nw-pager">{{ $conversations->onEachSide(1)->links() }}</div>
        @endif
    @endif
</aside>
<script>
    // Inbox realtime: when this member's unread count changes (new message, read elsewhere),
    // re-render the conversation list from the server. Without a socket the list is as before.
    (function () {
        var busy = false;
        function refresh() {
            if (busy) return;
            busy = true;
            fetch(location.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
                .then(function (r) { return r.ok ? r.text() : null; })
                .then(function (html) {
                    if (!html) return;
                    var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('msg-list');
                    var current = document.getElementById('msg-list');
                    if (fresh && current) current.innerHTML = fresh.innerHTML;
                })
                .catch(function () {})
                .then(function () { busy = false; });
        }
        function start() {
            if (!window.Echo) return;
            var list = document.getElementById('msg-list');
            window.Echo.private('user.' + list.dataset.userId).listen('.unread.changed', function () { refresh(); });
        }
        if (window.Echo) { start(); } else { window.addEventListener('fecapme:echo-ready', start, { once: true }); }
    })();
</script>
