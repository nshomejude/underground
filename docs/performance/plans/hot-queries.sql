\pset pager off
\set v 2005
SET jit = off;

\echo '##### Q1 directory listed + search (page 1, latest)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from member_profiles where member_profiles.slug is not null and member_profiles.visibility != 'hidden'
 and exists (select * from users where member_profiles.user_id = users.id and users.email_verified_at is not null
   and exists (select 1 from membership_applications as ma where ma.email = users.email and ma.status = 'approved')
   and exists (select 1 from identity_verifications as iv where iv.user_id = users.id and iv.status = 'approved' and (iv.expires_at is null or iv.expires_at > now())))
 and member_profiles.user_id != :v
 and not exists (select 1 from connections as bc where bc.status = 'blocked' and ((bc.requester_id = :v and bc.addressee_id = member_profiles.user_id) or (bc.addressee_id = :v and bc.requester_id = member_profiles.user_id)))
 and (member_profiles.display_name ilike '%cacao%' or member_profiles.headline ilike '%cacao%' or member_profiles.organisation_name ilike '%cacao%'
      or exists (select * from users where member_profiles.user_id = users.id and users.name ilike '%cacao%'))
 order by member_profiles.id desc limit 12 offset 0;

\echo '##### Q1b directory count(*) for paginator (same predicate, no search)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select count(*) from member_profiles where member_profiles.slug is not null and member_profiles.visibility != 'hidden'
 and exists (select * from users where member_profiles.user_id = users.id and users.email_verified_at is not null
   and exists (select 1 from membership_applications as ma where ma.email = users.email and ma.status = 'approved')
   and exists (select 1 from identity_verifications as iv where iv.user_id = users.id and iv.status = 'approved' and (iv.expires_at is null or iv.expires_at > now())))
 and member_profiles.user_id != :v
 and not exists (select 1 from connections as bc where bc.status = 'blocked' and ((bc.requester_id = :v and bc.addressee_id = member_profiles.user_id) or (bc.addressee_id = :v and bc.requester_id = member_profiles.user_id)));

\echo '##### Q1c directory countries() (runs on every directory page)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select distinct member_profiles.country from member_profiles where member_profiles.slug is not null and member_profiles.visibility != 'hidden'
 and exists (select * from users where member_profiles.user_id = users.id and users.email_verified_at is not null
   and exists (select 1 from membership_applications as ma where ma.email = users.email and ma.status = 'approved')
   and exists (select 1 from identity_verifications as iv where iv.user_id = users.id and iv.status = 'approved' and (iv.expires_at is null or iv.expires_at > now())))
 and member_profiles.country is not null and member_profiles.country != '' order by member_profiles.country;

\echo '##### Q2 matches: candidates by sector/role (latest updated, cap)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from member_profiles where member_profiles.slug is not null and member_profiles.visibility != 'hidden'
 and exists (select * from users where member_profiles.user_id = users.id and users.email_verified_at is not null
   and exists (select 1 from membership_applications as ma where ma.email = users.email and ma.status = 'approved')
   and exists (select 1 from identity_verifications as iv where iv.user_id = users.id and iv.status = 'approved' and (iv.expires_at is null or iv.expires_at > now())))
 and member_profiles.user_id != :v
 and (member_profiles.sectors @> '["technology-innovation"]' or member_profiles.supply_chain_roles @> '["buyer"]' or member_profiles.supply_chain_roles @> '["financier"]')
 order by member_profiles.updated_at desc limit 200;

\echo '##### Q2b tierSlugs (whereIn emails)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select ma.email, mt.slug from membership_applications as ma inner join membership_tiers as mt on mt.id = ma.tier_id
 where ma.status = 'approved' and ma.email in ('perf1001@perf.fecapme.test','perf1002@perf.fecapme.test','perf5003@perf.fecapme.test','perf9004@perf.fecapme.test') order by ma.submitted_at;

\echo '##### Q3 connections hub: accepted list (involving) + counts'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from connections where (requester_id = :v or addressee_id = :v) and status = 'accepted' order by responded_at desc limit 20;
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select count(*) from connections where blocked_by = :v and status = 'blocked';

\echo '##### Q4 conversations list (OpenConversationIds + order by last_message_at)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from conversations where id in (select conversations.id from conversations inner join connections on connections.id = conversations.connection_id
  where connections.status = 'accepted' and (connections.requester_id = :v or connections.addressee_id = :v))
 order by last_message_at is null, last_message_at desc, id desc limit 20;

\echo '##### Q4b last message per conversation (MAX(id) group by)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select max(id) as id from messages where conversation_id in (select id from conversations order by last_message_at desc nulls last limit 20) group by conversation_id;

\echo '##### Q5 poll: new messages after id / seenId / global unread badge'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from messages where conversation_id = (select conversation_id from messages group by 1 order by count(*) desc limit 1) and id > 0 order by id asc limit 100;
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select max(id) from messages where conversation_id = (select conversation_id from messages group by 1 order by count(*) desc limit 1) and sender_id = :v and read_at is not null;
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select count(*) as aggregate from messages where read_at is null and sender_id != :v and conversation_id in (select conversations.id from conversations
  inner join connections on connections.id = conversations.connection_id where connections.status = 'accepted' and (connections.requester_id = :v or connections.addressee_id = :v));

\echo '##### Q5b unread digest sweep (scheduler)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from messages where read_at is null and notified_at is null and created_at <= now() - interval '15 minutes' order by id asc;

\echo '##### Q6 motion vote tally / own vote / turnout count'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select choice, SUM(weight) as weight, COUNT(*) as voters from votes where motion_id = (select min(id) from motions) group by choice order by choice;
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select count(*) from votes where motion_id = (select min(id) from motions);
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select motion_id, count(*) as n from votes group by motion_id;

\echo '##### Q7 dues invoices by member / admin list by status'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from dues_invoices where user_id = :v order by year desc, id desc limit 100;
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from dues_invoices where status = 'issued' and year = 2026 order by id desc limit 50;
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from dues_invoices order by id desc limit 50;

\echo '##### Q8 payments by intent / provider ref / payer history / admin list'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select * from payment_intents where id = 'pi_perf_12345';
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select * from payment_intents where provider = 'mtn' and provider_reference = 'PR000000012345';
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select * from payment_intents where payer_user_id = :v order by created_at desc limit 20;
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select * from payment_intents where status = 'succeeded' order by created_at desc limit 50;
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select * from payment_intents where status in ('pending','processing') and updated_at < now() - interval '5 minutes' order by updated_at limit 500;

\echo '##### Q9 ledger trial balance (year) / general ledger by prefix'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select a.code as code, a.name as name, COALESCE(SUM(l.debit_minor),0) as debit, COALESCE(SUM(l.credit_minor),0) as credit
 from ledger_lines as l inner join ledger_entries as e on e.id = l.entry_id inner join ledger_accounts as a on a.id = l.account_id
 where e.chart = 'syscohada' and l.entry_date between '2026-01-01' and '2026-03-31' group by a.code, a.name order by a.code;
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select l.* from ledger_lines as l inner join ledger_entries as e on e.id = l.entry_id inner join ledger_accounts as a on a.id = l.account_id
 where e.chart = 'syscohada' and (l.account_code = '521' or l.account_code like '521%') and l.entry_date between '2026-03-01' and '2026-03-31' order by l.entry_date, l.id limit 500;

\echo '##### Q10 analytics rollup activity counters (daily job)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select count(*) from votes where created_at between now() - interval '1 day' and now();
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select count(*) from connections where status = 'accepted' and responded_at between now() - interval '1 day' and now();
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select count(*) from connections where created_at between now() - interval '1 day' and now();
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select count(*) from membership_applications where submitted_at between now() - interval '1 day' and now();
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select a.email, a.country, a.updated_at, t.slug from membership_applications as a inner join membership_tiers as t on t.id = a.tier_id where a.status = 'approved' order by a.id;

\echo '##### Q11 revenue-share summary (quarter)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select sum(gross_minor) from revenue_allocations where currency = 'XAF' and occurred_on between '2026-01-01' and '2026-03-31' and beneficiary_id = 1 and kind = 'allocation';
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select purpose as k, beneficiary_id, COALESCE(SUM(amount_minor),0) as share, COALESCE(SUM(gross_minor),0) as gross, COUNT(*) as n
 from revenue_allocations where currency = 'XAF' and occurred_on between '2026-01-01' and '2026-03-31' group by purpose, beneficiary_id order by purpose;

\echo '##### Q12 company growth aggregates'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from company_financial_reports where status in ('submitted','acknowledged') and currency = 'XAF';
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select c.region, count(*), sum(r.revenue_minor) from company_financial_reports r join companies c on c.id = r.company_id
 where r.status in ('submitted','acknowledged') and r.currency = 'XAF' and r.fiscal_year = 2025 group by c.region;

\echo '##### Q13 company directory search (trigram)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from companies where deleted_at is null and status = 'active' and (legal_name ilike '%sanaga agro%' or trade_name ilike '%sanaga agro%') order by legal_name limit 20;
