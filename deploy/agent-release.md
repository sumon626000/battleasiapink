# Agent release

The manual deposit flow uses the existing wallet review queue. An administrator configures a currency, a current BAC rate, an enabled payment channel and its receiving wallet. Verify the actual merchant account transfer and reference before approving deposits. No payment provider credentials are included.

## Scope

The production environment supports agent applications, review, referral codes and real deposit history. Direct trading, commission credits, marketplace orders, the gateway simulator and the notification relay run only in local development or tests. Do not set APP_ENV to local on a public host. The KYC form records date of birth and a manual decision. It does not verify documents.

## Release sequence

1. Save the current release identifier and take fresh private backups of the live database and both code trees. Keep runtime environment and user uploads. Check that the backup can be restored.
2. Prepare a release outside public_html with the Laravel changes. Check the installed app version and review pending migrations. The eight migrations dated 2026_12_28 create the agent and trial tables. Use php artisan migrate --pretend first. Apply only the reviewed migrations in filename order with php artisan migrate --force --path=database/migrations/<filename>. Do not run seeders.
3. Switch Laravel code, rebuild caches used by the host and restart workers. Verify authenticated wallet, agent profile, application and review endpoints. Confirm that trial routes are unavailable on production. Review wallet.config and fraud.act assignments and receiving addresses.
4. Publish the changed Shop and Admin assets, then their index files, retaining previous assets for rollback. Purge the site cache. Check unauthorized access, mobile and desktop admin queues, deposits and receipts before accepting payments.
5. If verification fails, restore the prior application and frontend releases. Keep the additive tables and audit data. Reconcile transactions before any database restore.

The older FTP workflow targets a different release and cannot run these migrations. Do not use it to publish this change.

## Development

Run npm ci and npm run build in agent-ui. Run npm run relay there for local WebSocket notifications. Run php tests/agent-local.php and php tests/gateway-local.php from the local Laravel folder. Tests use rollback transactions and require local demo accounts. The relay binds to 127.0.0.1 only.
