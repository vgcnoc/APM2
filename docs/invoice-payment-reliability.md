# Invoice payment reliability

Manual invoice payments commit the receipt, allocations, invoice statuses, audit trail and desired connection state in one database transaction. Customer/invoice row locks serialize competing manual payments. A UUID `request_key` uniquely identifies one submission, including partial payments; replaying the same key/payload returns success without another payment. Reusing it for a different payload is rejected. Old clients without a key still cannot pay an already settled invoice. Intentional excess payments on an outstanding invoice retain the existing allocation behavior.

No router I/O runs in the manual payment request or payment-saved callback. The existing `billing_isolation_pending` flag is a durable outbox; a failed synchronization remains pending. `billing:sync-pending` rotates across pending customers and respects read-only standby mode. Billing disconnects only target fresh accounting sessions and only close acknowledged session rows. A response describes pending synchronization, not a guarantee that the customer's device is already online.

## Deployment

1. Back up the affected source and build manifest. Apply only the migration `2026_12_17_193000_create_invoice_payment_requests_table.php` before deploying clients that send request keys.
2. Deploy the service/controller/model/command changes and a frontend build from the current production sources, preserving unrelated production changes.
3. On the active server only, install the units under `deploy/systemd/` into `/etc/systemd/system/`, reload systemd and enable/start `vizbill-billing-sync.timer`. Paths in these units target `/var/www/vizbill`; adapt explicitly for a different active-server path.
4. Check `php artisan billing:sync-pending --dry-run`, the timer/service result, login, manifest assets, and replication. Do not submit a real payment as a smoke test.
5. Keep all schedulers and the timer off on the standby. Before promoting a standby, fence the old primary and explicitly grant/enable the correct writer credentials. The command also refuses a MariaDB read-only server.

Application code and assets are not synchronized by database replication. Deploy them separately to a standby before relying on it. Never automatically roll back/drop payment request receipts after traffic has used them. Historical duplicate/overpaid payments require business confirmation; this fix does not delete or alter them.

## Tests

`php vendor/bin/phpunit --bootstrap vendor/autoload.php tests/Feature/InvoicePaymentAtomicityTest.php tests/Feature/BillingConnectionRetryTest.php tests/Feature/BillingIsolationTest.php tests/Feature/BillingKnownSessionDisconnectTest.php`

SQLite tests use isolated in-memory fixtures. Production deployment should additionally exercise competing submissions against an isolated MariaDB test schema, never real customer invoices.
