# Accounting API (finance staff)

Double-entry ledger (SYSCOHADA / SYCEBNL charts), periods, bank statements, budgets, reports and the Sage export. Keys must belong to a finance admin; the scopes are staff scopes checked by the `accounting.key` middleware. Posting rules and the Sage layout: [docs/accounting/README.md](../accounting/README.md).

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /accounting/{resource} | accounting:read | Accounts, entries, periods, statements, budgets |
| GET | /accounting/entries/{id} | accounting:read | One entry |
| GET | /accounting/reports/{report} | accounting:read | Financial reports |
| GET | /accounting/exports/sage | accounting:read | Sage 100 CSV export |
| POST | /accounting/entries | accounting:write | Manual entry |
| POST | /accounting/entries/{id}/reverse | accounting:write | Reverse an entry |
| POST | /accounting/periods/close | accounting:write | Close a month |
| POST | /accounting/statements, /accounting/statements/reconcile | accounting:write | Import / reconcile statements |
| PUT | /accounting/budgets, /accounting/accounts | accounting:write | Budgets, chart mapping |

## Example

```bash
curl -s "https://fecapme.example/api/v1/accounting/exports/sage?from=2026-09-01&to=2026-09-30" -H "Authorization: Bearer $FINANCE_KEY" -o sage-2026-09.csv
```

Full schemas: `GET /api/v1/openapi.json`.
