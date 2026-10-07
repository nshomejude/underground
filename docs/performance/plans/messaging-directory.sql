\pset pager off
SET jit = off;
\echo '##### P1 poll new messages (hot conversation 1001, viewer 1005)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select * from messages where conversation_id = 1001 and id > 4990000 order by id asc limit 100;
\echo '##### P2 poll seenId'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select max(id) from messages where conversation_id = 1001 and sender_id = 1005 and read_at is not null;
\echo '##### P3 unread badge (viewer 1005)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select count(*) as aggregate from messages where read_at is null and sender_id != 1005 and conversation_id in (select conversations.id from conversations
  inner join connections on connections.id = conversations.connection_id where connections.status = 'accepted' and (connections.requester_id = 1005 or connections.addressee_id = 1005));
\echo '##### P4 markRead'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select id from messages where conversation_id = 1001 and sender_id != 1005 and read_at is null;
\echo '##### P5 conversation list last-message (MAX(id) per conv for 20 convs of viewer)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select max(id) from messages where conversation_id in (select conversations.id from conversations inner join connections on connections.id = conversations.connection_id
  where connections.status = 'accepted' and (connections.requester_id = 1005 or connections.addressee_id = 1005)) group by conversation_id;
\echo '##### P6 anti-spam countIdentical'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select count(*) from messages where conversation_id = 1001 and sender_id = 1005 and body = 'x' and created_at >= now() - interval '1 minute';
\echo '##### D1 directory search realistic term (logist)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from member_profiles where member_profiles.slug is not null and member_profiles.visibility != 'hidden'
 and exists (select * from users where member_profiles.user_id = users.id and users.email_verified_at is not null
   and exists (select 1 from membership_applications as ma where ma.email = users.email and ma.status = 'approved')
   and exists (select 1 from identity_verifications as iv where iv.user_id = users.id and iv.status = 'approved' and (iv.expires_at is null or iv.expires_at > now())))
 and member_profiles.user_id != 2005
 and (member_profiles.display_name ilike '%mbarga 77%' or member_profiles.headline ilike '%mbarga 77%' or member_profiles.organisation_name ilike '%mbarga 77%'
      or exists (select * from users where member_profiles.user_id = users.id and users.name ilike '%mbarga 77%'))
 order by member_profiles.id desc limit 12;
\echo '##### D2 directory search rewrite: no correlated users.name OR arm (display_name mirrors users.name)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from member_profiles where member_profiles.slug is not null and member_profiles.visibility != 'hidden'
 and exists (select * from users where member_profiles.user_id = users.id and users.email_verified_at is not null
   and exists (select 1 from membership_applications as ma where ma.email = users.email and ma.status = 'approved')
   and exists (select 1 from identity_verifications as iv where iv.user_id = users.id and iv.status = 'approved' and (iv.expires_at is null or iv.expires_at > now())))
 and member_profiles.user_id != 2005
 and (member_profiles.display_name ilike '%mbarga 77%' or member_profiles.headline ilike '%mbarga 77%' or member_profiles.organisation_name ilike '%mbarga 77%'
      or member_profiles.user_id in (select id from users where users.name ilike '%mbarga 77%'))
 order by member_profiles.id desc limit 12;
\echo '##### D3 directory page 1 no filter (latest id)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from member_profiles where member_profiles.slug is not null and member_profiles.visibility != 'hidden'
 and exists (select * from users where member_profiles.user_id = users.id and users.email_verified_at is not null
   and exists (select 1 from membership_applications as ma where ma.email = users.email and ma.status = 'approved')
   and exists (select 1 from identity_verifications as iv where iv.user_id = users.id and iv.status = 'approved' and (iv.expires_at is null or iv.expires_at > now())))
 and member_profiles.user_id != 2005
 and not exists (select 1 from connections as bc where bc.status = 'blocked' and ((bc.requester_id = 2005 and bc.addressee_id = member_profiles.user_id) or (bc.addressee_id = 2005 and bc.requester_id = member_profiles.user_id)))
 order by member_profiles.id desc limit 12;
\echo '##### D4 payments admin list by status'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select * from payment_intents where status = 'succeeded' order by created_at desc limit 50;
