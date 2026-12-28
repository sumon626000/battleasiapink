# Agent release

The manual deposit flow uses the existing wallet review queue. An administrator configures a currency, a current BAC rate, an enabled payment channel and its receiving wallet. Verify the actual merchant account transfer and reference before approving deposits. No payment provider credentials are included.

## Scope

Trial stock, trial orders, gateway simulation and WebSocket relay remain local only. Never enable local mode on a public host. The separate manual desk uses actual wallet balances and is OFF by default. Do not use an existing player's account as the commission fund.

## Manual desk prerequisites

- Run the three 2026_12_29 agent migrations after the 2026_12_28 migrations. Require GD, working encryption keys and the Laravel scheduler every minute. Keep identity data and request bodies out of logs and client monitoring. Review retention, backup access and operating requirements before collecting real documents.
- Existing agents must pass the document check to regain trading access. The applicant submits a date of birth and an ID image privately from Agent centre. A reviewer with wallet.config and fraud.act inspects it against the application before deciding. This is human review only. Images are encrypted in the database, cleared after the decision and cleared after seven pending days by the scheduler. Backups have separate retention.
- Keep AGENT_MANUAL_ENABLED=false through staging verification. Configure AGENT_ORDER_MAX and AGENT_CUSTOMER_DAILY_MAX in BAC. Defaults are 1000 and 3000. Set AGENT_COMMISSION_WALLET_ID only to a dedicated funded platform wallet. Exercise permissions and balance reconciliation with separate test identities before enabling the server switch. Configure each country's currency and rate, verify settlement instructions, set limits, then opt in each market individually. Manual trading is independent from Shop deposits. No automatic payment provider is connected.
- Buyers and sellers must meet account and age checks. A customer request reserves no funds until agent acceptance. Accepting holds the seller's BAC. Check actual receipt independently before releasing. A payment reference alone cannot establish payment. Unaccepted requests expire in 15 minutes. Overdue holds go to review after 30 minutes. Resolve disputes from the agent record. A separate admin must settle commission after admin-mediated release. Disabling new trades leaves existing obligations accessible.
- Test authenticated staging workflows, ledger reconciliation, concurrent requests and recovery before allowing real funds. Check all agent queues after migration.

## Release sequence

1. Save the current release identifier and take fresh private backups of the live database and both code trees. Keep runtime environment and user uploads. Check that the backup can be restored.
2. Prepare a release outside public_html with the Laravel changes. Check the installed app version and review pending migrations. The eight migrations dated 2026_12_28 create the agent and trial tables. Use php artisan migrate --pretend first. Apply only the reviewed migrations in filename order with php artisan migrate --force --path=database/migrations/<filename>. Do not run seeders.
3. Switch Laravel code, rebuild caches used by the host and restart workers. Verify authenticated wallet, agent profile, application and review endpoints. Confirm that trial routes are unavailable on production. Review wallet.config and fraud.act assignments and receiving addresses.
4. Publish the changed Shop and Admin assets, then their index files, retaining previous assets for rollback. Purge the site cache. Check unauthorized access, mobile and desktop admin queues, deposits and receipts before accepting payments.
5. If verification fails, restore the prior application and frontend releases. Keep the additive tables and audit data. Reconcile transactions before any database restore.

The older FTP workflow targets a different release and cannot run these migrations. Do not use it to publish this change.

## Development

Run npm ci and npm run build in agent-ui. Run npm run relay there for local WebSocket notifications. Run php tests/agent-local.php and php tests/gateway-local.php from the local Laravel folder. Tests use rollback transactions and require local demo accounts. The relay binds to 127.0.0.1 only.
