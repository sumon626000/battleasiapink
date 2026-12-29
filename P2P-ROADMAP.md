# BAC P2P

## A · Foundation
1. Existing flows and authorization audit
2. Shared shop controls, typography and states
3. Responsive navigation and theme checks
4. Market catalogue, wallet currencies, languages, international dial codes and viewer time zone
5. Market controls, staff permissions and audit history

Shop route /user/shop?agent=p2p uses the existing account and order APIs. The centre remains the application and agent workspace. The market tab is sandbox-only. An account without a country must set it in the player profile. A phone prefix never determines eligibility.

Admin → Wallet overview → BAC agents → P2P · Countries & access. Wallet configuration permission is required. Select an unconfigured country, an enabled wallet currency and comma-separated languages. New markets start paused. Enabling applications does not start manual trading. Manual orders require the server feature, market and trading flags, eligibility and a current rate. Pausing clears both flags. Existing order handling is separate. Review channel configuration before opening a market. Currency changes for existing markets are intentionally outside this form.

No additional tables are required for A. Reuse bac_agent_markets, bac_agents, agent_manual_orders and the existing audit log. Test in the local Laravel directory with php tests/p2p-foundation.php. The test uses a rollback transaction and needs seeded users, a currency and an unused country. Confirm production schema and take a backup before deployment.

## B · Agent management
6. Worldwide application intake and tracking
7. Verification, approval and separate per-agent P2P and direction permissions
8. Public profile and stable identifier
9. Presence, schedules and holiday mode
10. Stock, deposits and new agent limits

### Local test guide

Apply 2026_12_30_010000_agent_access.php before deploying B. Existing P2P grants default to off. Applications can be collected from unconfigured countries. Paused markets remain blocked. Approval still needs an enabled market and verified account. Configure the order cap, trading directions and external deposit verification under the individual agent in the admin console. No deposit is collected or returned by this form.

In a local Laravel environment, run php artisan db:seed --class=P2PPreviewSeeder manually. The seeder creates isolated sandbox agents and a pending applicant with random inaccessible passwords. It never changes existing users. It is not registered for deployment. Open /user/shop?agent=market using a Bangladesh test account. Dhaka Arcade accepts both directions, Delta Play only sells and Padma Games is on holiday. Availability is declared by the agent and constrained by local working hours. It does not imply a live browser session.

Run php tests/agent-local.php and php tests/p2p-foundation.php against a local test database. Both use rollback transactions.

## C · Customer marketplace
11. Offer list, buy and sell filters
12. Same-country matching and fair allocation
13. Local payment instructions, currency and rates
14. Quotes, fees and confirmation
15. Favourites, repeats, reports, blocking and alerts

Run migration 2026_12_30_230000_agent_preferences before serving C. Test locally at /user/shop?agent=p2p. Sandbox BAC never represents a payment. Offers prioritize availability and lower daily order volume, with final selection by the customer. Repeat pre-fills a recent completed order for review. Blocking stops new reservations, leaving existing order history accessible. Reports enter the audit log as wallet.agent_report. Online notices refresh on the open market page every 30 seconds. Manual trading remains subject to existing flags, rates and wallet checks.

## D · Orders
16. Escrow, locking and expiry
17. Payment, release, cancellation, refunds and duplicate prevention
18. Private chat, read state and quick replies
19. Attachments, previews and translation
20. Disputes and evidence review

D requires migration 2026_12_30_231000_manual_case_notes and the Laravel scheduler. Manual requests expire after 15 minutes. Acceptance holds the seller’s BAC for payment. Reserved and payment-reported stages each allow 30 minutes before escalation. Expiry of a hold never implies a refund or release. In a dispute, review chat evidence and record a participant-visible decision. Quick replies have offline English and Bengali equivalents. Free text translation depends on browser Translator support and the installed language pair. No chat messages are sent to an external translation service.

## E · Reputation
21. Verified reviews and replies
22. Rank rules and progress
23. Leaderboards and moderation
24. Agent income and commission reporting
25. Notifications, receipts and exports

E requires 2026_12_30_232000_agent_reviews. Trial and manual ratings stay separate. A customer may rate each completed order once. The agent can reply once. Staff with wallet configuration access can publish or hide both texts from the order. A new reply hides both until reviewed. The five highest matching rated agents are sorted by mean stars (two decimals), votes, completed trades and ascending ID. Blocked agents are excluded. Order notices are in-page while viewing the list. Receipts use the browser print dialog and CSV covers the current page.

## F · Release
26. Fraud controls and account security
27. Analytics and audit
28. Freeze, recovery and monitoring
29. Accessibility, concurrency, performance and end-to-end regression
30. Backup, migration, deployment and verification

Keep public trading disabled until the remaining authorization, settlement, operational and country reviews pass. Verify customer and agent layouts in both themes and admin in light mode at each stage.

F · Operations
Manual customers can have up to three unresolved orders. Suspending or freezing an agent disables listing and availability, cancels unfunded requests and moves held orders into manual dispute review. No automatic payout. Check the order evidence and verify accounts before any release. Reinstate through suspended status, approval, then explicit P2P permission. Monitor past-deadline counts alongside the every-minute agent-manual-expiry schedule. Use the Manual disputes filter for held cases. Run local rollback tests before release and never run demo seeds in production.
