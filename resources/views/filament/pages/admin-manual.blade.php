<x-filament-panels::page>
    <style>
        .manual { color: #1f2937; line-height: 1.65; font-size: 0.95rem; max-width: 72rem; }
        .dark .manual { color: #e5e7eb; }
        .manual h2 { font-size: 1.25rem; font-weight: 700; margin: 2rem 0 0.75rem; padding-bottom: 0.4rem; border-bottom: 2px solid #f59e0b; }
        .manual h3 { font-size: 1rem; font-weight: 600; margin: 1.25rem 0 0.4rem; }
        .manual p, .manual li { margin: 0.35rem 0; }
        .manual ul, .manual ol { padding-left: 1.4rem; }
        .manual ul { list-style: disc; }
        .manual ol { list-style: decimal; }
        .manual code { background: rgba(120, 113, 108, 0.15); padding: 0.1rem 0.35rem; border-radius: 0.25rem; font-size: 0.85rem; }
        .manual table { width: 100%; border-collapse: collapse; margin: 0.75rem 0; font-size: 0.875rem; }
        .manual th, .manual td { border: 1px solid rgba(120, 113, 108, 0.25); padding: 0.45rem 0.6rem; text-align: left; vertical-align: top; }
        .manual th { background: rgba(245, 158, 11, 0.12); font-weight: 600; }
        .manual .toc { display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 0.4rem 1rem; background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.35); border-radius: 0.5rem; padding: 0.9rem 1.1rem; margin: 1rem 0; }
        .manual .toc a { color: #b45309; text-decoration: none; font-weight: 500; }
        .dark .manual .toc a { color: #fbbf24; }
        .manual .toc a:hover { text-decoration: underline; }
        .manual .flow { display: flex; flex-wrap: wrap; align-items: center; gap: 0.35rem; margin: 0.6rem 0; }
        .manual .flow span { background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.4); border-radius: 9999px; padding: 0.15rem 0.7rem; font-size: 0.8rem; font-weight: 600; white-space: nowrap; }
        .manual .note { background: rgba(59, 130, 246, 0.08); border-left: 4px solid #3b82f6; padding: 0.6rem 0.9rem; border-radius: 0.25rem; margin: 0.75rem 0; }
        .manual .warn { background: rgba(239, 68, 68, 0.08); border-left: 4px solid #ef4444; padding: 0.6rem 0.9rem; border-radius: 0.25rem; margin: 0.75rem 0; }
    </style>

    <div class="manual">
        <p>
            This manual explains every screen in the <strong>DarkStore Dharan Operations Hub</strong> — the staff
            panel used to manage the storefront's orders, catalog, stock, delivery and settings. Everything below is
            also reachable from the left sidebar.
        </p>

        <div class="toc">
            <a href="#signing-in">1. Signing In</a>
            <a href="#dashboard">2. Dashboard</a>
            <a href="#orders">3. Orders</a>
            <a href="#floor-ops">4. Warehouse Floor Operations</a>
            <a href="#products">5. Products &amp; Variants</a>
            <a href="#import">6. Importing Products (CSV)</a>
            <a href="#categories">7. Categories{{ config('catalog.brands_enabled') ? ' & Brands' : '' }}</a>
            <a href="#inventory">8. Inventory</a>
            <a href="#cities">9. Cities &amp; Warehouses</a>
            <a href="#delivery">10. Delivery Agents</a>
            <a href="#free-delivery">11. Free Delivery Matrix</a>
            <a href="#coupons">12. Coupons</a>
            <a href="#returns">13. Return Requests</a>
            <a href="#settings">14. Settings</a>
            <a href="#audit">15. Audit Logs</a>
            <a href="#routine">16. Daily Routine (Quick List)</a>
            <a href="#rider">17. Rider Panel (Delivery App)</a>
            <a href="#manager">18. Warehouse Manager Access</a>
            <a href="#rider-onboarding">19. Rider onboarding</a>
            <a href="#vendor-onboarding">20. Vendor onboarding</a>
            <a href="#kyc-checklist">21. KYC document checklist</a>
            <a href="#location-requests">22. Location change requests</a>
            <a href="#vendor-payouts">23. Vendor payouts</a>
            <a href="#expiry">24. Expiry suspensions</a>
            <a href="#popups">25. Storefront popups</a>
            <a href="#public-pages">26. Help &amp; legal pages</a>
            <a href="#test-otp">27. Test OTP mode</a>
            <a href="#rider-offers">28. Rider delivery offers</a>
            <a href="#delivery-areas">29. Delivery areas</a>
        </div>

        <h2 id="signing-in">1. Signing In</h2>
        <ul>
            <li>Open <code>/admin</code> on the site and log in with your staff email and password.</li>
            <li>Only staff accounts can enter. Customer accounts are refused at the door; customer registration
                happens on the storefront, not here.</li>
            <li>If you are signed out mid-task, log in again — unsaved form input is lost.</li>
        </ul>

        <h2 id="dashboard">2. Dashboard</h2>
        <p>First screen after login. Four live counters at the top:</p>
        <ul>
            <li><strong>Today's Fast Orders</strong> — orders placed today.</li>
            <li><strong>Today's Revenue</strong> — value of today's orders (cancelled excluded).</li>
            <li><strong>Out for Delivery</strong> — orders currently with riders.</li>
            <li><strong>Low Stock Alerts</strong> — variants at or below their warehouse reorder level. Red means act now.</li>
        </ul>

        <h2 id="orders">3. Orders</h2>
        <p>
            The <strong>Orders</strong> screen lists every order, newest first. Use the search box for an order
            number or customer name, and the filters for <em>Status</em>, <em>Payment Status</em>, <em>City</em>,
            <em>Warehouse</em> and the <em>Placed At</em> date range.
        </p>
        <h3>Row actions (per order)</h3>
        <ul>
            <li><strong>View</strong> — full detail: items, customer, delivery address, assigned rider and payment summary.</li>
            <li><strong>Update Status</strong> — the normal way to move an order forward. Pick the new status and type
                a short reason (required — it is recorded in the order history and audit log).</li>
            <li><strong>Cancel</strong> — only shown while the order is still cancellable (before the store has packed it).
                A reason is required. Cancelling automatically releases the reserved stock back to the warehouse.</li>
        </ul>
        <h3>Order lifecycle</h3>
        <div class="flow">
            <span>Pending</span> → <span>Confirmed</span> → <span>Processing</span> → <span>Packed</span> →
            <span>Ready for Dispatch</span> → <span>Dispatched</span> → <span>Delivered</span>
        </div>
        <p>From almost any state an order can also become <strong>Cancelled</strong> (before packing) or
            <strong>Returned</strong> (after delivery).</p>
        <div class="note">Always use <strong>Update Status</strong> or <strong>Cancel</strong> to change an order's
            state — never edit status by hand. The action records the transition, the timestamp and who did it.</div>

        <h2 id="floor-ops">4. Warehouse Floor Operations</h2>
        <p>
            The picker/packer workbench. Choose a warehouse at the top (staff with an assigned warehouse get it
            pre-selected) and you get a kanban board of that warehouse's active orders:
        </p>
        <table>
            <thead>
                <tr><th>Column</th><th>Meaning</th><th>Button moves it to</th></tr>
            </thead>
            <tbody>
                <tr><td>New</td><td>Confirmed, not started</td><td>Start Picking → Picking</td></tr>
                <tr><td>Picking</td><td>Items being collected</td><td>Finish Packing → Packing</td></tr>
                <tr><td>Packing</td><td>Items packed, bag being sealed</td><td>Mark Ready → Ready for Dispatch</td></tr>
                <tr><td>Ready</td><td>Staged at the dispatch bay</td><td>Dispatch → Dispatched (assigns a rider)</td></tr>
                <tr><td>Dispatched</td><td>Handed to a rider</td><td>—</td></tr>
            </tbody>
        </table>
        <ul>
            <li><strong>Dispatch</strong> assigns an active rider for that city automatically (and marks the delivery
                as assigned). Use it only when the bag is physically leaving.</li>
            <li><strong>Barcode / SKU scan</strong> — type or scan a SKU and submit. The board answers whether that SKU
                is needed by any order still in New or Picking, and in which order. Handy for sorting a pile of items.</li>
        </ul>

        <h2 id="products">5. Products &amp; Variants</h2>
        <p>
            A <strong>Product</strong> is the shelf concept (name,{{ config('catalog.brands_enabled') ? ' brand,' : '' }} category, photo). A <strong>variant</strong>
            is a buyable pack size (500ml bottle, 1kg bag…) with its own SKU, barcode and price.
        </p>
        <h3>Create / edit a product</h3>
        <ol>
            <li>Products → <strong>New product</strong>.</li>
            <li>Type the <strong>name</strong> — the slug (used in the storefront URL) is filled automatically for new
                products; you can adjust it.</li>
            <li>Choose {{ config('catalog.brands_enabled') ? 'brand and ' : '' }}category, set the status: <code>active</code> (visible), <code>inactive</code>
                (hidden) or <code>draft</code>.</li>
            <li>Pick a <strong>primary image</strong> and any <strong>gallery images</strong> from the media library
                (upload new ones right in the picker).</li>
            <li>Add a description, then <strong>Save</strong>.</li>
        </ol>
        <h3>Variants tab</h3>
        <p>Open a product (or right after creating it) and use the <strong>Variants (Pack Sizes)</strong> section:</p>
        <ul>
            <li><strong>Variant name</strong> — e.g. “500ml Pouch”. The SKU is suggested automatically on create if the SKU field is empty.</li>
            <li><strong>SKU</strong> — must be unique; this is what the storefront and the floor scanner match on.</li>
            <li><strong>Barcode</strong>, <strong>Base Price (Rs)</strong>, <strong>Weight (kg)</strong>.</li>
            <li><strong>Cash on Delivery</strong> — allow or block COD for this variant.</li>
            <li><strong>Total Stock</strong> column shows the summed stock across warehouses (green = available, red = zero).</li>
        </ul>

        <h2 id="import">6. Importing Products (CSV)</h2>
        <p>
            Bulk-create or update products from a spreadsheet. On the Products list use
            <strong>Import Products</strong> (top-right), upload a CSV, map your columns, and run it. Re-importing the
            same file updates existing products instead of duplicating them (matching is by slug).
        </p>
        <table>
            <thead>
                <tr><th>CSV column</th><th>Required</th><th>Notes</th></tr>
            </thead>
            <tbody>
                <tr><td>Product Name</td><td>Yes</td><td>The product title.</td></tr>
                <tr><td>Slug</td><td>No</td><td>Leave blank to generate from the name. An existing slug is updated, not duplicated.</td></tr>
                <tr><td>Category</td><td>No</td><td>Must exactly match an existing category name.</td></tr>
                @if(config('catalog.brands_enabled'))
                <tr><td>Brand</td><td>No</td><td>Must exactly match an existing brand name.</td></tr>
                @endif
                <tr><td>Description</td><td>No</td><td>Up to 5000 characters.</td></tr>
                <tr><td>Status</td><td>No</td><td><code>active</code>, <code>inactive</code> or <code>draft</code>. Defaults to active.</td></tr>
                <tr><td>Image URL</td><td>No</td><td>Direct link to a photo; add it later from the media library if blank.</td></tr>
            </tbody>
        </table>
        <div class="note">Create the categories{{ config('catalog.brands_enabled') ? ' and brands' : '' }} first — the importer will not invent them. After import,
            add variants (SKUs/prices) and put stock into Inventory; imported products without a variant are not
            sellable yet.</div>

        <h2 id="categories">7. Categories{{ config('catalog.brands_enabled') ? ' & Brands' : '' }}</h2>
        <ul>
            <li><strong>Categories</strong> — name, slug, sort order, image and status. Set a
                <strong>parent category</strong> to build a multi-level tree (e.g. Groceries › Rice › Basmati);
                top-level chips on the storefront open the whole subtree, and products always count toward every
                ancestor. The table shows the full path, and the system refuses category loops.</li>
            @if(config('catalog.brands_enabled'))
            <li><strong>Brands</strong> — name and slug only. Used for filtering and product pages.</li>
            @endif
        </ul>

        <h2 id="inventory">8. Inventory &amp; the Stock Ledger</h2>
        <p>
            The <strong>Inventory &amp; Stock</strong> screen always works on <strong>one warehouse at a time</strong>.
            Pick the warehouse in the selector at the top; every row and every action on the page applies to that
            warehouse only.
        </p>
        <h3>Live stats (top of the page)</h3>
        <ul>
            <li><strong>Today's Orders</strong> / <strong>Active Orders</strong> — store order flow at a glance.</li>
            <li><strong>Today's Sales</strong> — money booked today (cancellations excluded).</li>
            <li><strong>Units Sold Today</strong> — counted from real stock-out ledger movements, not estimates.</li>
            <li><strong>Low Stock</strong> — rows at or below their reorder level. The stats refresh automatically.</li>
        </ul>
        <h3>Changing stock — only through actions</h3>
        <p>
            Quantities are never edited by hand. Every unit in or out is posted to the immutable
            <strong>Stock Ledger</strong> with who did it and why:
        </p>
        <ul>
            <li><strong>Add Stock</strong> (header button) — receive stock for any variant in this warehouse.</li>
            <li><strong>Adjust Stock</strong> (row action) — corrections: positive to add, negative to deduct
                (damage, shrinkage), reason mandatory.</li>
            <li><strong>Add Stock to Selected</strong> (bulk action) — tick several rows, add the same quantity to all.</li>
            <li><strong>Transfer</strong> (row action) — move unreserved stock to another warehouse. Creates paired
                Transfer Out / Transfer In ledger entries under one transfer code.</li>
            <li><strong>Ledger</strong> (row action) — quick look at the latest 25 movements for that SKU.</li>
            <li><strong>Import Stock CSV</strong> — bulk receive from a spreadsheet (columns: <code>SKU</code>,
                <code>Quantity</code>, <code>Reason</code>). Unknown SKUs fail the row instead of guessing.</li>
            <li><strong>Export Stock CSV</strong> — download the current warehouse's stock sheet.</li>
        </ul>
        <p>Only the <strong>Reorder Level</strong> stays editable on a row (Edit action).</p>
        <h3>Reading the ledger</h3>
        <ul>
            <li><strong>Opening</strong> — auto-created the first time a SKU moves in a warehouse; freezes the starting balance.</li>
            <li><strong>Stock In</strong> — purchases, returns, CSV imports, stock restores after cancellations.</li>
            <li><strong>Stock Out</strong> — sales, written automatically the moment an order's stock is committed. Links to the order number.</li>
            <li><strong>Transfer In / Transfer Out</strong> — paired rows sharing one <code>TRF-…</code> code.</li>
        </ul>
        <div class="note">The <strong>Stock Ledger</strong> page (sidebar) is read-only by design: search by SKU,
            filter by warehouse, movement type and date. Nobody — admin included — can edit or delete an entry.</div>

        <h2 id="cities">9. Cities &amp; Warehouses</h2>
        <ul>
            <li><strong>Cities</strong> — each city controls its own storefront experience: default delivery fee,
                free-delivery minimum, estimated delivery minutes, COD and prepaid toggles, plus the homepage
                <strong>banners</strong> and <strong>featured products</strong> shown to shoppers in that city.</li>
            <li><strong>Warehouses</strong> — the dark stores that fulfil orders (name, code, address, map location,
                status). Inventory and floor operations are organised per warehouse.</li>
        </ul>

        <h2 id="delivery">10. Delivery Agents</h2>
        <p>
            Your rider roster (menu: <strong>Riders</strong>). Only riders who are <strong>approved</strong>,
            <strong>trained</strong> and allowed to log in are offered when dispatching from the floor board.
            Riders now sign up themselves — see <a href="#rider-onboarding">Rider onboarding</a>.
        </p>

        <h2 id="free-delivery">11. Free Delivery Matrix</h2>
        <p>Rules that give customers free delivery and tell them why. Each rule has:</p>
        <ul>
            <li><strong>Rule name</strong> — shown to the customer, e.g. “Free delivery on 2+ Amul Butter”.</li>
            <li><strong>City</strong> — leave empty to apply in all cities.</li>
            <li><strong>Specific product</strong> <em>or</em> <strong>any product in a category</strong> — the trigger.</li>
            <li><strong>Minimum quantity</strong> of that product/category (defaults to 1).</li>
            <li><strong>Minimum cart subtotal (Rs)</strong> — optional extra condition, or use alone as a city-wide threshold.</li>
            <li><strong>Active</strong> toggle to switch the rule on/off without deleting it.</li>
        </ul>
        <div class="note">If several rules match the same cart, the best one wins at checkout. Test new rules by
            adding the product to a storefront cart for the right city.</div>

        <h2 id="coupons">12. Coupons</h2>
        <ul>
            <li><strong>Code</strong> — what the customer types, e.g. <code>DHARANFAST</code>.</li>
            <li><strong>City</strong> — restrict to one city, or leave empty for all cities.</li>
            <li><strong>Type / value</strong> — fixed rupees off or a percentage, with an optional
                <strong>maximum discount</strong> cap for percentages.</li>
            <li><strong>Minimum order</strong>, <strong>usage limit</strong> and <strong>status</strong>.</li>
        </ul>

        <h2 id="returns">13. Return Requests</h2>
        <p>
            Requests raised by customers from their storefront account appear here for review. Open a request to see
            the order, reason and items, and update its status as you process it.
        </p>

        <h2 id="settings">14. Settings</h2>
        <p>Store-wide content used across the site:</p>
        <ul>
            <li><strong>Store name</strong>, store <strong>icon</strong> and <strong>favicon</strong>.</li>
            <li><strong>SEO defaults</strong> — meta title, meta description and social share image.</li>
            <li><strong>Contact page content</strong> — the text shown on the storefront contact page.</li>
        </ul>

        <h2 id="audit">15. Audit Logs</h2>
        <p>
            A read-only, searchable history of important actions — who changed what, when and why (including order
            status changes from the floor board and this panel). Use it to answer “who cancelled this order?”.
        </p>

        <h2 id="routine">16. Daily Routine (Quick List)</h2>
        <ol>
            <li>Open the <strong>Dashboard</strong> — check Low Stock Alerts first.</li>
            <li><strong>Warehouse Floor Operations</strong> — work New orders through Picking → Packing → Ready.</li>
            <li><strong>Dispatch</strong> ready bags so riders get assigned.</li>
            <li><strong>Orders</strong> — filter <em>Dispatched</em> and confirm deliveries; mark <strong>Delivered</strong>.</li>
            <li>Top up <strong>Inventory</strong> for anything the dashboard flagged, then re-check Products/Variants.</li>
        </ol>

        <h2 id="rider">17. Rider Panel (Delivery App)</h2>
        <p>
            Delivery boys get their own lightweight panel at <code>/rider</code> — separate from this admin panel.
        </p>
        <h3>Creating a rider login</h3>
        <ol>
            <li>Delivery Agents → edit or create the agent.</li>
            <li>Set an <strong>email</strong> and <strong>password</strong> (both required for new agents) and keep
                the status <code>active</code> — inactive agents cannot log in.</li>
            <li>Give the rider the URL <code>/rider</code> with that email and password.</li>
        </ol>
        <h3>What the rider sees</h3>
        <ul>
            <li><strong>My Deliveries</strong> — every order dispatched to them, with the customer's address, phone,
                item list and the COD cash amount to collect.</li>
            <li>Buttons move the delivery forward: <strong>Picked Up</strong> → <strong>Out for Delivery</strong> →
                <strong>Delivered</strong> (also marks the order delivered) or <strong>Failed Attempt</strong>
                (with a retry button afterwards).</li>
            <li>Riders only ever see and act on their own orders.</li>
        </ul>
        <div class="note">Assign riders as usual from <strong>Warehouse Floor Operations → Dispatch</strong>; the
            order appears in that rider's list immediately.</div>

        <h2 id="manager">18. Warehouse Manager Access</h2>
        <p>
            A staff account with the <strong>warehouse manager</strong> role and an assigned warehouse is a
            middle-man admin: they log into this same panel (<code>/admin</code>) but only ever see and touch
            <strong>their own store</strong>.
        </p>
        <ul>
            <li><strong>Visible screens:</strong> Dashboard (stats for their store only), Warehouse Floor Operations
                (pinned to their store, no switcher), Orders (their store only), Inventory &amp; Stock (locked to
                their store), Stock Ledger (their store only), Warehouses (their own row), Return Requests (their
                store's orders) and this Manual.</li>
            <li><strong>Hidden screens:</strong> Products, Categories,{{ config('catalog.brands_enabled') ? ' Brands,' : '' }} Cities, Coupons, Free Delivery Matrix,
                Delivery Agents, Settings and Audit Logs stay super-admin only.</li>
            <li>Stock actions, transfers and order status changes behave exactly as described above — but always
                inside their own warehouse.</li>
        </ul>
        <div class="note">Creating the account and assigning the store is a super-admin job (run on the server):
            give the user role <code>warehouse_manager</code> and set their <code>warehouse_id</code>. Without an
            assigned store, a warehouse manager has no restrictions yet — assign it right away.</div>

        <h2 id="rider-onboarding">19. Rider onboarding</h2>
        <p>
            Riders register at <code>/rider/register</code> with their mobile number (verified by SMS code), choose
            their city and vehicle, then complete a 5-step verification: personal details &amp; address, identity,
            vehicle documents (skipped for bicycles), home hub &amp; payout, and the agreement. Until approved they
            only see their verification and status pages.
        </p>
        <ul>
            <li><strong>Who reviews:</strong> super admins and delivery coordinators (menu: Riders → <em>Pending review</em> tab).</li>
            <li><strong>Steps:</strong> open the rider → <em>Start review</em> → approve or reject each document in the
                <em>KYC documents</em> table (click Front/Back to view; <em>Reveal</em> shows the number and is logged)
                → <em>Approve</em>. If something is wrong, reject that document with a reason and use
                <em>Request changes</em>; the rider re-uploads only the rejected documents.</li>
            <li><strong>Before the first order:</strong> after the onboarding session, press <em>Mark training complete</em>.
                Approved but untrained riders are never dispatched.</li>
            <li><strong>Control:</strong> <em>Suspend</em> (releases orders not yet picked up back to dispatch),
                <em>Reactivate</em>, <em>Account → Block login</em>, <em>Text password reset link</em>, and Edit for any field
                including hub and base location. Every action is audited.</li>
        </ul>

        <h2 id="vendor-onboarding">20. Vendor onboarding</h2>
        <p>
            Vendors are consignment suppliers: DarkStore holds the stock and sells under its own name, so
            <strong>customers never see vendor names</strong>. Vendors register at <code>/vendor/register</code> (PAN,
            business type, verified mobile) and complete: business details, business documents, authorized person,
            pickup location, payout, agreement.
        </p>
        <ul>
            <li><strong>Who reviews:</strong> super admins and catalog managers (menu: Vendors). Same review steps as riders.
                You can also <em>Add vendor</em> for walk-in suppliers and <em>Upload document</em> on their behalf.</li>
            <li><strong>Products:</strong> approved vendors submit products and their supply price (cost). Submissions
                appear under Products with status <em>Pending review (vendor)</em>. Add photos, set a city selling price
                for every pack, then <em>Approve</em> (blocked until prices exist) or <em>Request changes</em>.</li>
            <li><strong>Suspending a vendor</strong> takes all their live products off the storefront; reactivating
                restores exactly those products.</li>
        </ul>

        <h2 id="kyc-checklist">21. KYC document checklist</h2>
        <table>
            <tr><th>Document</th><th>Who</th><th>Required when</th><th>Check</th></tr>
            <tr><td>Selfie</td><td>Rider</td><td>Always</td><td>Face clear, matches ID photo</td></tr>
            <tr><td>Citizenship (Nagarikta) or National ID</td><td>Rider / vendor's authorized person</td><td>Always (either one)</td><td>Name matches; front and back; NID is 10 digits</td></tr>
            <tr><td>Driving license</td><td>Rider</td><td>Scooter / motorcycle</td><td>Category A (or K for scooter); not expired</td></tr>
            <tr><td>Bluebook (Billbook)</td><td>Rider</td><td>Scooter / motorcycle</td><td>Registration number; tax renewal valid</td></tr>
            <tr><td>Third-party insurance</td><td>Rider</td><td>Scooter / motorcycle</td><td>Policy valid; vehicle matches bluebook</td></tr>
            <tr><td>Police clearance</td><td>Rider</td><td>Optional</td><td>Recent issue date</td></tr>
            <tr><td>PAN certificate (IRD)</td><td>Vendor</td><td>Always</td><td>9-digit PAN matches the form</td></tr>
            <tr><td>Company (OCR) or firm registration</td><td>Vendor</td><td>Always (by business type)</td><td>Name and number match</td></tr>
            <tr><td>VAT certificate</td><td>Vendor</td><td>VAT registered</td><td>VAT number = PAN</td></tr>
            <tr><td>Food license (DFTQC)</td><td>Vendor</td><td>Supplies food</td><td>Not expired</td></tr>
            <tr><td>Tax clearance</td><td>Vendor</td><td>Optional</td><td>Fiscal year (e.g. 2082/83)</td></tr>
            <tr><td>Bank proof (cheque / letter)</td><td>Vendor; rider paid by bank</td><td>See left</td><td>Account holder name matches legal name</td></tr>
        </table>

        <h2 id="location-requests">22. Location change requests</h2>
        <p>
            Riders (city, hub, base point) and vendors (pickup address) have a fixed location. They request a change
            from their panel; review it under <strong>Location requests</strong>, comparing current and proposed, then
            approve (applied immediately) or reject with a reason (texted to them). You can also edit a location
            directly from the rider or vendor record.
        </p>

        <h2 id="vendor-payouts">23. Vendor payouts</h2>
        <p>
            Vendors are owed <em>quantity × supply price</em> for every unit in orders <strong>delivered</strong> in a
            period (the price is frozen at checkout). They see their statement under <em>Sales &amp; settlement</em>.
            Finance (and super admins) record each payment under <strong>Vendor payouts</strong>: vendor, period,
            amount, reference. A payout above the period's balance is refused, and payouts cannot be edited — record a
            correcting entry instead.
        </p>

        <h2 id="expiry">24. Expiry suspensions</h2>
        <p>
            Every morning the system texts reminders 30 and 7 days before a license, bluebook, insurance, food license
            or tax clearance expires. When a <strong>required</strong> document expires the rider or vendor is
            suspended automatically (riders' unstarted orders go back to dispatch). They can upload the renewed
            document themselves from their status page; review and approve it as usual. Suspensions you make by hand
            can only be lifted by an admin.
        </p>

        <h2 id="popups">25. Storefront popups</h2>
        <p>
            Announcements (sales, delivery notices, new products) shown to customers as a popup. Menu:
            <strong>Storefront popups</strong> &rarr; <em>New popup</em>.
        </p>
        <ul>
            <li><strong>Content:</strong> title, optional text, image and one button. The button link is a page on this
                site such as <code>/products/ilam-tea</code> or a full <code>https://</code> link.</li>
            <li><strong>Where:</strong> <em>Every storefront page</em>, <em>Home page only</em>, <em>Product page(s)</em>
                (pick one product, or leave empty for all product pages) or <em>Specific page</em> by path, e.g.
                <code>/checkout</code> or <code>/help*</code> (<code>*</code> matches anything).</li>
            <li><strong>How often:</strong> <em>Once per visitor</em> (shows again after you edit it), <em>once per browser
                session</em>, or <em>every page load</em>.</li>
            <li><strong>When:</strong> optional <em>Show from</em> / <em>Show until</em>; switch <em>Active</em> off to hide it
                at once.</li>
        </ul>
        <div class="note">Only one popup shows on a page: the most specific one wins (product, then page path, then home,
            then every page), and among equals the newest. Popups are not shown until the customer has chosen a city.</div>

        <h2 id="public-pages">26. Help &amp; legal pages</h2>
        <p>
            The public <code>/help</code> page (footer: <em>Help &amp; How-to</em>) explains ordering, delivery, payments,
            cancellations and returns, accounts, and step by step how to become a rider or supplier, with the documents
            needed. Point applicants there before they sign up. The <code>/privacy-policy</code> page is the formal privacy
            policy; its contact address is <code>privacy@</code> plus the site domain, so make sure that mailbox exists.
            Changing the text of these pages needs the developer.
        </p>

        <h2 id="test-otp">27. Test OTP mode</h2>
        <p>
            For testing rider and vendor signup before SMS is live, the developer can set <code>OTP_TEST_MODE=true</code>
            on the server. Signup then accepts the fixed code in <code>OTP_TEST_CODE</code> (default <code>123456</code>)
            and sends no SMS. Customer login and password reset always use real SMS codes.
        </p>
        <div class="warn">While test mode is on, anyone can sign up as a rider or vendor with a phone number they do not own.
            Turn it off as soon as SMS works, and check new applicants&rsquo; phone numbers during review.</div>

        <h2 id="rider-offers">28. Rider delivery offers</h2>
        <p>
            Riders pick their own orders, the way DoorDash works. When picking starts on an order with no rider, it appears
            on the <strong>Offers</strong> screen of every approved, online rider in that city, with the rider pay shown up
            front. The first rider to tap <em>Accept</em> gets it; that pay is saved on the order as the rider&rsquo;s earning
            (shown as <em>Rider Pay</em> on the order).
        </p>
        <ul>
            <li><strong>Pay settings</strong> are per city (Cities &rarr; edit): base pay, boost amount, maximum pay and boost
                interval. Defaults: Rs 50, +Rs 10 every 2 minutes, up to Rs 100.</li>
            <li>If nobody accepts, the pay rises automatically each interval until it reaches the maximum.</li>
            <li>On Warehouse Floor Operations each card shows the current offer and how long it has waited. A red
                <em>No rider at max pay &mdash; assign manually</em> badge means the offer has sat at the maximum for a full
                interval: pick a rider in the dropdown on the Ready card and dispatch.</li>
            <li>Staff can always choose a rider directly; the rider is paid what the offer had reached at that moment
                (or the base pay).</li>
            <li>Before accepting, riders see only the drop-off area, item count, cash to collect, rough distance and pay
                &mdash; never the customer&rsquo;s name, phone or street address.</li>
            <li>Riders switch themselves Online/Offline, but cannot go offline while they hold an unfinished delivery.
                A rider can hold at most 2 open deliveries at once. Declined offers come back to that rider if the pay rises.</li>
        </ul>

        <h2 id="delivery-areas">29. Delivery areas (Area / Chowk / Ward)</h2>
        <p>
            Customers choose their <strong>Area / Chowk / Ward</strong> from a list you set up under <strong>Delivery areas</strong>;
            they cannot type their own. Each area belongs to a city and has its own delivery fee, delivery time, minimum order
            and cash-on-delivery setting. Set an area to <em>Hidden</em> to stop new orders there without deleting it.
        </p>
        <div class="warn">A city with no active areas falls back to a typed area box, so add areas for every city you deliver to.
            Saved addresses created before this change keep their typed area.</div>

        <div class="warn">Superadmin housekeeping: the seeded admin account starts with a default password — change
            it, and keep one shared ops login out of customer hands. Backups of the database run from the server;
            ask the developer before big bulk imports.</div>
    </div>
</x-filament-panels::page>
