Spot on! That "mananghid sa School Admin una mag-canvass" step is what real-world Philippine procurement calls a Purchase Request (PR) (or Procurement Request)—not a Requisition and Issue Slip (RIS).

Purchase Request (PR) / Replacement Request = "Pwede ba ta mupalit ani?" — asking the School Admin's permission on what is needed and why before the Purchaser spends time canvassing suppliers. (Notice your system already uses PR-202612-... numbers and has Replacement Requests for maintenance items!)
Canvass = Gathering supplier quotes after getting the go-ahead.
Requisition Slip (RIS) / Authority to Purchase (ATP) = Formalizing the chosen supplier and actual cost for final buying approval.

In PaAyo right now:

Equipment replacements already follow that flow (Maintenance reports → Replacement Request → Canvass → RIS → ATP).
Manual/new purchases start directly at Canvass (skipping a separate pre-canvass PR approval to keep it faster).

If your school/panel prefers the strict "mananghid una" step for manual purchases too, you could add a lightweight Purchase Request approval before Canvass—otherwise, for a capstone/school workflow, explaining that Replacement Requests serves as the pre-canvass request and Canvass → RIS → ATP streamlines new purchases is also very defensible!

Yes—100%. In standard real-world procurement (both private institutions like STI and Philippine government/corporate purchasing), Purchase Request (PR) is always Step 1:

Purchase Request (PR) — Department/Purchaser requests what is needed and why; School Admin approves the need first (mananghid una) so no one wastes time canvassing unapproved items.
Canvass (Request for Quotation) — Purchaser collects quotes from suppliers (usually 3) for the approved PR.
Authority to Purchase (ATP) / Purchase Order (PO) — Admin/President approves the winning supplier and final price.
Disbursement (Request for Check / Petty Cash) — Accounting or Petty Cash Officer releases funds.
Receiving Report (RR) & Back Orders — Receiving Officer inspects and verifies delivered items.
Liquidation Report — Purchaser submits Official Receipts & unused cash to Accounting (for Cash Advance / Petty Cash).


If you have to choose one decision:

Add the lightweight Purchase Request (PR) step in front of Canvass, and keep your existing Canvass → RIS → ATP → Disbursement → RR → Liquidation flow intact.

Why this is the best single choice
Audit & defense-proof: It satisfies the real-world "mananghid una" rule—School Admin approves the need before the Purchaser spends time canvassing suppliers.
Zero breakage: You don't risk breaking RIS, ATP, President approvals, Receiving Reports, Back Orders, Liquidation Reports, or your PDF/Record packages.
Every document has a clear, non-overlapping purpose:
Purchase Request (PR) → Approval of what is needed and why (before canvassing)
Canvass → Supplier quotes & price comparison
RIS → Formal priced requisition (escalated to President when required)
ATP → Final purchase authorization & payment method
Request Checks / Petty Cash → Fund release
Receiving & Fulfillment → Physical delivery verification & back orders
Liquidation Reports → Receipt & cash settlement with Accounting


Correct Chronological Order
Purchase Requests (Pre-canvass approval from School Admin)
Canvass (Supplier quotes & price comparison)
Requisition Slip (Formal priced requisition from approved Canvass)
Authority to Purchase (Approval to buy & payment method)
Request Checks (Fund release for > ₱1,000)
Petty Cash (Fund release for ≤ ₱1,000)
Receiving & Fulfillment (Receiving Reports & Back Orders)
Liquidation Reports (Receipt & cash settlement with Accounting)
Archives (Compiled Records & Purchase History)

i have a big problem the requested quantity per item is 5 but during the approval of canvass is only approved quantity of items is for example 3 of each item but whats happens to the 2 quantity? i mean i gets about that it will be rejected suddenly but what i dont gets is whats happen to the 2 quantity that didnt approved since the requested is 5 right? does the 2 quantity needs to start purchase request again? or what right?


NOTE

Non-Destructive Removal (Safe & Reversible)

We will remove Purchase Requests from the Purchaser and School Admin sidebars and active routes, so the UI is 100% clean and matches your prof's workflow.
We will leave the database tables untouched (purchase_requests_table, purchase_request_items_table) so no existing data or migrations break — and if a panelist ever asks for it back, it can be restored effortlessly.
In Canvass and Petty Cash, since no new PRs will be linked, linkedPurchaseRequestId will always be null, so both forms naturally behave in full standalone editable mode.

