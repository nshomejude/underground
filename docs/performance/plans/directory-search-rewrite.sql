\pset pager off
SET jit = off;
BEGIN;
CREATE INDEX tmp_mp_search ON member_profiles USING gin ((coalesce(display_name,'') || ' ' || coalesce(headline,'') || ' ' || coalesce(organisation_name,'')) gin_trgm_ops);
ANALYZE member_profiles;
\echo '##### R1 directory search with single search expression (rewrite)'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from member_profiles where member_profiles.slug is not null and member_profiles.visibility != 'hidden'
 and exists (select * from users where member_profiles.user_id = users.id and users.email_verified_at is not null
   and exists (select 1 from membership_applications as ma where ma.email = users.email and ma.status = 'approved')
   and exists (select 1 from identity_verifications as iv where iv.user_id = users.id and iv.status = 'approved' and (iv.expires_at is null or iv.expires_at > now())))
 and member_profiles.user_id != 2005
 and (coalesce(display_name,'') || ' ' || coalesce(headline,'') || ' ' || coalesce(organisation_name,'')) ilike '%mbarga 77%'
 order by member_profiles.id desc limit 12;
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)
select * from member_profiles where member_profiles.slug is not null and member_profiles.visibility != 'hidden'
 and exists (select * from users where member_profiles.user_id = users.id and users.email_verified_at is not null
   and exists (select 1 from membership_applications as ma where ma.email = users.email and ma.status = 'approved')
   and exists (select 1 from identity_verifications as iv where iv.user_id = users.id and iv.status = 'approved' and (iv.expires_at is null or iv.expires_at > now())))
 and (coalesce(display_name,'') || ' ' || coalesce(headline,'') || ' ' || coalesce(organisation_name,'')) ilike '%logistics%'
 order by member_profiles.id desc limit 12;
ROLLBACK;
\echo '##### R2 count with estimated total instead of exact (reltuples) shown for reference'
EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) select country, count(*) from member_profiles where slug is not null and visibility <> 'hidden' group by country;
