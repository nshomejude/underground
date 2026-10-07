# FECAPME ERP: administrator guide

For FECAPME staff. All admin pages live under `/admin` and require: signed in, the **admin** flag, and
**two-factor authentication** (2FA). Finance pages (`/admin/finance`, `/admin/payments`, revenue share,
project expenses) additionally require the **finance** role. Every admin mutation is audited.

Amounts are in FCFA (XAF, no decimals).

## 1. Roles

| Role | How it is granted | Can do |
|---|---|---|
| **Admin** | `/admin/users` > Toggle admin | All `/admin` pages except finance |
| **Finance** | Admin with `is_finance` set | Payments, reconciliation, manual payments and refunds, accounting, revenue share, project expenses and second approvals |
| **Operator** (Opesware) | Row in `revenue_share_operators` linking the user to the `opesware` beneficiary | Read-only `/operator/revenue-share` and the revenue-share API for its own share |
| **Investor** | Member applies at `/investments/apply`; staff approve | Express interest in rounds and open data rooms when granted |
| **Partner** | Benefit partner with an operator account | Redeem its own vouchers (`/admin/benefits/redeem` or API `vouchers/redeem`) |
| **Member** | Approved membership application | Everything in the member guide |

## 2. Two-factor authentication

1. Go to **Account > Security** (`/account/security`) and click **Enable 2FA**.
2. Scan the QR code with an authenticator app, enter the 6-digit code to confirm.
3. Save the recovery codes. Regenerate them from the same page; **Disable** requires a fresh code.

Admins without confirmed 2FA are redirected to set it up before any `/admin` page.

[screenshot: /account/security 2FA setup with QR code]

## 3. Member applications and approvals

1. **Admin > Applications** (`/admin/applications`) lists applications by status.
2. Open one, check company and contact details, the tier requested and the verification documents.
3. **Approve**: the member account is activated and the **registration invoice** for the tier is issued
   (`fees.registration.invoiced.v1`). **Decline** with a reason: the applicant is notified.
   Before or after approval, **Change tier** on the application page moves the applicant or member to
   any tier, including **Honorary/Special**, which is never offered on the public pages and can only be
   assigned here. The member's certificate and card then show the new tier.

Membership tiers (**Admin > Membership Tiers**): Micro/Small Enterprise and Startup (rank 1), Standard
Company and Cooperative/Association (rank 2), Institutional/Corporate Partner and Honorary/Special
(rank 3). Each tier has its own **certificate title** (printed on the membership certificate and shown
on the verify page) and an **Open to public applications** switch (off for Honorary/Special). The rank
drives voting, API scopes and benefit eligibility.
4. Identity and company verification is reviewed at **Admin > Verifications**: Approve, Reject, ask for
   more information, or add internal notes.
5. Plan change requests: **Admin > Plan requests** > Approve / Decline.

[screenshot: /admin/applications/{reference} with Approve and Decline]

## 4. Fees (Admin > Fees, `/admin/fees`)

| Fee | Where set | Default |
|---|---|---|
| Registration fee (frais d'inscription), per tier | Fees > Tiers | 10,000 FCFA every tier |
| Membership fee (cotisation annuelle), per tier | **Dues > Schedules** (`/admin/dues/schedules`) | 50,000 FCFA every tier, current year |

Honorary/Special members get the same default fees; waive their registration invoice and dues
invoice (Waive, with a reason) if the federation decides they do not pay.
| Certificate printed on security paper | Fees > Prices | 10,000 FCFA |
| Certificate printed and framed | Fees > Prices | 25,000 FCFA |
| Membership card printing | Fees > Prices | 5,000 FCFA |

- Price changes apply to new invoices and requests only; each change is audited (`fees.price.updated.v1`).
- **Waive a registration invoice**: Fees > Registration > Waive, with a mandatory reason.

[screenshot: /admin/fees tier and price tables]

## 5. Dues (Admin > Dues, `/admin/dues`)

1. **Schedules**: create one per tier and year (amount, due date). Edit or delete before issuing.
2. **Issue**: generates the year's invoices for every approved member (`dues.invoice.issued.v1`). Safe to
   re-run: members already invoiced are skipped.
3. **Waive** an invoice with a reason (hardship, honorary member...).
4. **Export** CSV for follow-up. Unpaid dues affect company standing (directory and benefits eligibility).

## 6. Print request fulfilment (Admin > Print requests)

Queue at `/admin/print-requests`. Statuses move forward once the member has paid:
`pending_payment -> paid -> printing -> ready -> collected` or `delivered` (also `cancelled`, `refunded`). Documents: `membership_certificate`, `petition_certificate`, `membership_card`; the fee code (security paper or framed) sets the finish.

1. Filter by **paid**. For cards, open **Card** to get the print-ready card.
2. Set the status at each step and add a note (the member is notified, `printing.request.status_changed.v1`).
3. Pickup is at the FECAPME office (Yaoundé) unless delivery was requested.
4. **Refund** a paid request that cannot be fulfilled (finance). Export CSV for the printer.

## 7. Companies (Admin > Companies)

Review registrations, change status (approve, suspend), review uploaded legal documents (accept/reject),
edit details and export the registry.

## 8. Investment

- **Investor approvals**: Admin > Investments > Investors > Approve / Reject (`investment.investor.reviewed.v1`).
- **Round moderation**: Admin > Investments > Moderate: approve publication, request changes or take down.
- **Financial reports**: Admin > Financials: open the submitted yearly report, check the attachment,
  **Accept** or **Return** with a comment. Corrections create a new revision. Export CSV.

## 9. Proposals -> motion (Admin > Proposals)

1. Proposals reaching the support threshold appear as **Review requested**.
2. Decision: **Start review**, **Needs changes**, **Reject** (reason required) or **Accept**.
3. **Promote** an accepted proposal: a motion is created for voting (`governance.proposal.promoted.v1`).
4. Moderate reported comments (hide with reason).
5. Manage motions at **Admin > Motions** (create, cancel, close, export results).

## 10. Petitions (Admin > Petitions)

1. **Moderate** new petitions: approve (opens it) or reject with reason.
2. **Close** when the period ends; **Deliver** to the addressee, recording the delivery date.
3. Certificates: the petition record certificate and signatory certificates are PDFs with a QR code
   verifiable at `/verify/{token}`. **Revoke** a certificate with a reason if issued in error.

## 11. Benefits and partners (Admin > Benefits)

1. **Benefit partners**: create the partner organisation and link its operator account.
2. **Benefits**: create (title, partner, discount, eligibility, quota, validity), edit, change status
   (draft, active, paused, ended).
3. **Redeem**: enter a member's voucher code at the counter.
4. **Report**: claims and redemptions per benefit and partner.

## 12. Projects transparency (`/admin/projects/{project}/transparency`)

- **Funding**: set the goal; contributions by mobile money are confirmed automatically. Record manual or
  grant contributions (finance).
- **Status** transitions, **milestones** (complete them), **updates** (published to the public page).
- **KPIs** and readings; **beneficiaries** (counts and named beneficiaries, with consent).
- **Expenses** (finance): category, amount, receipt. Expenses **above 1,000,000 FCFA** need a
  **second finance admin** to approve before they are published and posted to the ledger.

[screenshot: project transparency page with expense awaiting second approval]

## 13. Payments and reconciliation (Admin > Payments, finance)

- **Payments**: every intent with channel (MTN MoMo / Orange Money / manual), status and provider id.
- **Reconciliation**: exceptions where the provider and the ERP disagree (paid at provider but pending
  here, amount mismatch...). Open each, check the provider statement, **Resolve** with a note.
- **Manual payment**: record a cash or bank payment against an invoice, attach the proof.
- **Refund**: from the payment detail page; partial refunds allowed. Refunds reverse the revenue share
  and post reversing ledger entries.

## 14. Accounting (Admin > Finance, `/admin/finance`)

- **Charts**: SYSCOHADA (operating) and SYCEBNL (non-profit) account mapping. Map each logical account.
- **Entries**: automatic postings from payments, dues, subscriptions, contributions and expenses; add
  manual entries; **Reverse** instead of deleting.
- **Periods**: close a month once reconciled; closed periods refuse new postings.
- **Statements**: import bank / MoMo statements and reconcile lines.
- **Budgets** and **Reports**: trial balance, general ledger, balance sheet, income statement, budget vs actual.
- **Sage export**: `/admin/finance/exports/sage` for the external accountant (format in `docs/accounting/README.md`).

## 15. Revenue share (Admin > Finance > Revenue share)

| Payment purpose | Opesware | FECAPME |
|---|---|---|
| Registration fee | 72% | 28% |
| Membership fee (dues) and plan subscriptions | 72% | 28% |
| Certificate and card printing | 100% | 0% |
| Project contributions, donations | 0% | 100% |

1. **Allocations**: every successful payment is split automatically; refunds create negative allocations.
   Unknown purposes go 100% to FECAPME and are flagged **unmapped**. Export CSV.
2. **Rules**: change a split with an effective date (versioned; past allocations are not recomputed).
3. **Settlements**: record each payout to Opesware (amount, method bank/MTN/Orange/cash, reference, proof).
4. **Statements**: amount due, settled and balance per beneficiary and period.

## 16. Analytics and transparency

- **Admin > Analytics** (`/admin/analytics`): members, payments, dues, projects, benefits, opportunities,
  proposals and petitions; export each section as CSV.
- Public **/transparency** page: aggregated figures; groups smaller than the k-anonymity threshold are hidden.
