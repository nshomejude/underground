# Decision note: modular monolith, not microservices

| | |
|---|---|
| **Prepared by** | Mr Nshome, nshome@opesware.com, Douala, Cameroon |
| **Date** | 28 October 2026 |
| **Decision** | Keep FECAPME as a modular monolith (Laravel, PostgreSQL, Redis) for the 2,000-member target |
| **Status** | Accepted; revisit only on the triggers at the end |

## Position

Microservices solve two problems: many teams that must deploy independently, and components that need very different amounts of capacity. At about 2,000 members with a small team, FECAPME has neither problem. Splitting it would add cost and risk and fix nothing.

## Reasons

1. **The load is small.** The project's own capacity model (`docs/performance/capacity-model.md`) is sized for 1 million registered and 50,000 concurrently active members, about 4,850 requests per second at peak (a planning estimate, not a measurement at that size). 2,000 members is 4% of that peak even if every member were online at once, roughly 200 requests per second. One PostgreSQL primary behind PgBouncer, Redis and a few PHP workers is ample.
2. **The domain needs transactions.** One payment confirms, posts a double-entry ledger entry, updates dues, allocates revenue share and notifies the member. In one database that is a transaction plus an outbox event. Across services it becomes distributed sagas and compensating actions, the riskiest design for a system that handles money.
3. **We already have the useful parts of microservices.** Bounded contexts each have their own folders, service provider and route file. Contexts communicate through domain events published via a transactional outbox, with idempotent listeners. Web, queue workers (Horizon), outbox relay, websockets (Reverb) and scheduler run as separate processes from one image, so they scale and fail independently. Read replicas and connection pooling are supported by configuration.
4. **Operations stay simple.** One image, one CI pipeline, one database to back up and restore (`docs/runbooks/`). No service discovery, internal API versioning or distributed tracing to run. A new developer is productive with `composer setup`.
5. **Consistency and audit.** The ledger, payments and audit log live in one ACID store with one backup story. Splitting them is where reconciliation bugs come from.
6. **The decision is reversible.** Because contexts talk through events and have clear folders, one can be extracted later. Going the other way, merging microservices back into one system, almost never happens.
7. **Cost and speed.** Fewer servers, fewer moving parts, faster delivery, easier hiring.

## Known weakness (stated openly)

The layer boundaries are respected by convention, not enforced. In the Application layer, 164 of 691 files import directly from `Infrastructure`, and no dependency-checking tool is configured. Recommended action: add an architecture check (for example Deptrac) to CI so the boundaries that make a future extraction possible do not erode.

## Triggers to revisit

- One context needs very different scaling (for example heavy partner API traffic).
- Several independent teams are blocked by each other's releases.
- A component needs a different technology stack.
- Compliance requires isolating a data domain.

If a trigger is hit, extract that one context. Do not rewrite the platform.

## One-sentence summary

A modular monolith fits our load, team size and consistency needs, especially around money, and the event and module boundaries already in place keep the option to extract a service later.
