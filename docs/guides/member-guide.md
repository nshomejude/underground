# FECAPME ERP: member guide

Everything you can do as a FECAPME member, from joining to using the API. Amounts are in FCFA.
Payments use **MTN Mobile Money** or **Orange Money** with your Cameroon number (`6XX XX XX XX`).

## 1. Joining FECAPME

1. Go to **Membership** (`/membership`), choose your category and click **Apply**: Micro/Small
   Enterprise, Startup, Standard Company (most registered SMEs), Cooperative/Association or
   Institutional/Corporate Partner. Honorary/Special membership is conferred by FECAPME and cannot be
   applied for. Every category pays 10,000 FCFA registration and 50,000 FCFA per year, and receives its
   own membership certificate (for example "Startup Membership Certificate").
2. Fill in your company and contact details and submit. Keep your **application reference**; track it
   at `/membership/track`.
3. Create your account (`/register`) with the same email and verify the email link.
4. Complete **verification** (`/account/verification`): identity (ID document, selfie, consent) and
   company (RCCM, taxpayer number, documents).
5. When FECAPME approves your application you receive an email and your **registration invoice**.

[screenshot: /membership/apply/{tier} form]

## 2. Paying registration and membership fees

**Registration fee** (frais d'inscription, once): **Account > Registration fee**
(`/account/registration-fee`) > **Pay**.

**Membership fee** (cotisation annuelle, yearly): **Account > Dues** (`/account/dues`) > choose the
invoice > **Pay**.

How a mobile-money payment works:

1. Enter your MTN or Orange number. The operator is detected from the number.
2. You are sent to the payment status page. Approve the prompt on your phone and enter your PIN
   (MTN: `*126#` if no prompt; Orange: `#150*50#` to see pending approvals).
3. The page updates by itself to **Paid**. You get a receipt by email and the invoice shows **Paid**.
4. If it fails or expires (30 minutes), just pay again: you are never charged twice for the same click.

[screenshot: /payments/{id} status page "Confirm on your phone"]

Unpaid dues after the due date can suspend directory visibility and benefits.

## 3. Company profile

**Account > Company** (`/account/company`): logo, description, sectors, region, catalogue (products and
services), people, branches and legal documents (reviewed by FECAPME). Add colleagues as company members.
Your public profile appears at `/companies/{company}`.

## 4. Investment rounds

- **Raise funds**: Account > Company > **Investment** > New round (instrument, amount sought, use of
  funds, data-room documents) > **Publish**. FECAPME moderates before it is visible.
- Investors express interest; you **grant** or **decline** access to your data room.
- **Invest**: apply as investor at `/investments/apply`. Once approved, browse `/investments`,
  **Follow** rounds and **Express interest**; download documents when access is granted.

## 5. Yearly financials

Account > Company > **Financials**: enter revenue, net profit and headcount for the fiscal year, attach
the statements, **Submit**. FECAPME reviews it; corrections create a new revision. Figures feed the
anonymised growth analytics only.

## 6. Proposals

`/proposals` > **New proposal**: draft, edit, **Submit**. Other members **co-sign**; at the threshold
FECAPME reviews it and can **promote** it to a motion that all members vote on (Account > Votes).
Comment in the discussion and report abusive comments.

## 7. Petitions and certificates

`/petitions` > **Start a petition** (moderated before opening). **Sign** or withdraw your signature.
After closing and delivery, download the **petition certificate** and your **participation
certificate** (PDF with QR code; anyone can check it at `/verify/{token}`).

## 8. Benefits and vouchers

`/benefits`: partner discounts for members. **Claim** to get a voucher code, shown under **Account >
Benefits**. Show the code to the partner, who redeems it. Each voucher can be used once.

## 9. Opportunities and deals

- **Account > Opportunities**: post a buy, sell or partnership need; respond to others; accept or
  decline responses.
- **Network > Matches**: suggested members and opportunities; rate suggestions to improve them.
- **Account > Deals**: track your pipeline from lead to won or lost.

## 10. Projects and contributing

`/projects/{slug}` shows each FECAPME project's goal, money raised, spending (with receipts), KPIs,
beneficiaries and updates. **Contribute** with mobile money (from 500 FCFA). Your contribution appears
once the payment is confirmed.

## 11. Printed certificates and cards

**Account > Print requests** (`/account/print-requests`) > **New request**:

| Document | Price (default) |
|---|---|
| Certificate on security paper | 10,000 FCFA |
| Certificate, printed and framed | 25,000 FCFA |
| Membership card | 5,000 FCFA |

Choose pickup (FECAPME office, Yaoundé) or delivery, then **Pay**. Follow the status:
paid > printing > ready > collected / delivered. Cancel before paying if needed.

## 12. API keys

Integrate FECAPME with your own systems: **Account > API** (`/account/api`). Create a key (shown once),
see usage and, from tier rank 2, manage webhooks. Start with [the API docs](../api/README.md).

## 13. Security

Enable two-factor authentication under **Account > Security**. FECAPME will never ask for your
mobile-money PIN.
