# EasySaveGH payout validation — development acceptance checklist

Status initially: NOT RUN. Use synthetic funds/evidence on an isolated development environment. Keep an untouched DB and private storage backup; do not delete, edit or unseal journal history to repeat a test.

## A. Preparation
- [ ] Phase 3D.4A–D packages and local authorization fix merged, migrations through 120009 applied. Keep the preceding registered migrations, triggers, permissions and storage.
- [ ] Source and destination accounts correctly verified; payout source GL has sufficient posted funds. No fabricated ledger posting.
- [ ] At least three distinct funded completed challenges and independent officers (assigned reviewer, authorizer, processor, settlement officer, reconciliation proposer/verifier, statement importer/verifier as required). Independent verifier is not the payout processor or settlement verifier for external matching.
- [ ] Development clock enabled only on an allowlisted clone. Note reporting day and timestamps. If DEV_SIMULATED_DATE is used, move forward only when a completed reporting day is needed. Never rewrite posted timestamps. Verify the explicit database/database credentials before tests.
- [ ] Existing private payout, statement and original evidence files accessible.
- [ ] Baseline commands run and output recorded:

    php artisan finance:health-check
    php artisan dev:payout-closeout --baseline-only

## B. Three acceptance scenarios
Use three different challenges (otherwise the restored balance and active slot can belong to a later payout).

**A — successful settlement and match**
1. In customer portal select a fully funded, mature, completed challenge and request payout. Validate no blocking payout first via php artisan dev:payout-inspect CHALLENGE_ID. Assign/review/authorize with two distinct admin officers and current authorization evidence.
2. Independent processor reserves funds. Expect Approved, active_slot 1, exactly one v2 reservation. GHS 930 example: Dr 2001 930 / Cr 2003 930; customer savings liability goes from 930 to 0.
3. Prepare, start, record unique synthetic transfer reference/evidence. Expect Processing and TransferRecorded, no extra journal.
4. Independent settlement officer verifies and settles. Expect Settled both slots 1, one v3 settlement (Dr 2003 / Cr source cash asset), no second customer subledger debit.
5. Match the debit on an independently verified external statement using 3D.4D. First reconcile (unmatched debit/GL), then propose/approve & rerun. Final account-specific report must have status reconciled and source_close_ready=true. Include all account movements in the tested period. No new ledger journal during matching. Note external statement reconciliation run ID, not its UUID run_reference.

**B — confirmed no-transfer reversal**
1. Separate challenge: request, review, authorize and reserve. Either no instruction, prepared, or held with no recorded transfer.
2. Independent officer verifies UNIQUE synthetic no-transfer evidence + reason and reverses.
3. Expect Failed — Funds Restored, slot null; instruction (if any) Cancelled/Failed with slot null; 1 v2 + 1 v4 posting. Dr 2003 / Cr 2001, customer liability restored exactly. No cash entry.
4. Confirm the customer can request again if eligible. For final command do not actually reserve another payout on this challenge; otherwise current liability changes and the fixture must be recreated. Do not reopen the old request.

**C — record then hold**
1. Separate challenge: request, review, authorize, reserve, prepare/start and record unique synthetic proof.
2. Hold the recorded instruction. Expect Processing payout, Uncertain instruction, both active slots 1. Original reservation and recorded evidence intact; no settlement or reversal. Verify same customer cannot request again.
3. If same source as A, choose C's hold/prepare date after A's completed statement cutoff, or use a different source. If recorded debit appears in statement for C's period, reconcile and expect PAYOUT_DEBIT_WITHOUT_SETTLEMENT and PAYOUT_OUTSTANDING_AT_CUTOFF; do not use this discrepant report as A's passing report. Keep hold in place — never retry or reverse unknown recorded funds.

## C. Negative test matrix
Mark each result and preserve test output. A UI-disabled button alone is not proof of server-side rejection; existing opt-in tests exercise service/DB paths on a disposable clone.

| Test | Expected | Actual / status |
|---|---|---|
| Unfunded, not matured or not completed challenge | Payout eligibility blocked | NOT RUN |
| Unverified destination / unresolved scoped exception | Request or processing blocked | NOT RUN |
| Duplicate active payout | Rejected, original slot intact | NOT RUN |
| Same officer review + authorize | Rejected | NOT RUN |
| Stale or missing authorization evidence | Reserve rejected; hold/reopen fresh review | NOT RUN |
| Approve without sealed reservation | SQL/service rejects | NOT RUN |
| Forced audit failure during reserve | Atomic rollback, no orphan journal/posting | NOT RUN |
| Duplicate reservation / duplicate disbursement | Rejected | NOT RUN |
| Wrong amount or reused external proof/reference | Rejected | NOT RUN |
| Direct settle without sealed posting | SQL rejects | NOT RUN |
| Same processor independently settles | Rejected | NOT RUN |
| Forced audit failure during settlement | Atomic rollback | NOT RUN |
| Reversal of recorded/settled payout | Rejected, both slots retained | NOT RUN |
| Reversal without independent no-transfer evidence | Rejected | NOT RUN |
| Directly release request slot without reversal | SQL rejects | NOT RUN |
| Forced audit failure during reversal | Atomic rollback | NOT RUN |
| Duplicate reversal | Rejected, no double credit | NOT RUN |
| Wrong source/reference/amount for external debit | No eligible match | NOT RUN |
| Match self-approval or approval by settlement officer | Rejected | NOT RUN |
| Matched debit does not create another GL posting | Counts and seal unchanged | NOT RUN |
| Missing or modified statement or payout proof | Validation/closeout rejects | NOT RUN |
| Held recorded transfer appears on provider statement | Unmatched finding and close blocked | NOT RUN |
| New reservation after reversal | New reviewed request, old terminal retained | NOT RUN |
| Concurrent financial operation | Mutex prevents second operation until commit | NOT RUN |

## D. Daily and external reconciliation
Run after all three outcomes and the selected source statement period have ended:

    php artisan finance:reconcile --date=YYYY-MM-DD --officer=ID
    php artisan finance:reconcile-external STATEMENT_ID --officer=ID

Internal reporting accepts only completed days. Choose a day on/after all fixture journal postings and hold event, strictly before current application date. External reconciliation accepts verified statements for completed periods. The external report must belong to A and be most recent for that statement; the internal report must be latest for that reporting day. If needed, advance the development clock forward and clear cache; do not adjust the posted timestamps.

Get the numeric IDs from admin report detail URLs (or inspect via read-only Tinker queries, not run_reference UUIDs).
- Settled payout ID: ______
- Reversed payout ID: ______
- Held payout ID: ______
- Internal run ID: ______
- External run ID: ______

Final scenario command:

    php artisan dev:payout-closeout --settled=SETTLED_ID --reversed=REVERSED_ID --held=HELD_ID --internal-run=INTERNAL_RUN_ID --external-run=EXTERNAL_RUN_ID

Expected: PAYOUT CLOSEOUT: SCENARIO CHECKS PASSED (development only). Selected proofs are checked by SHA-256, not by external provider confirmation. A pass must not be treated as evidence that all account balances are reconciled in the real world. A held test payout can still occupy withdrawals payable; the balance is checked against all open reservations, not forced to zero.

## E. Automated regression tests
Default phpunit.xml runs SQLite. Use its normal targeted tests independent of the fixture DB:

    php artisan test --filter='PayoutAuthorizationEvidenceTest|PayoutPreReservationHoldTest|SavingsPayoutWorkflowTest|PayoutDisbursementWorkflowTest|PayoutExceptionPolicyTest|PayoutCloseoutCommandTest'

For MySQL/MariaDB fixture integration tests use a SEPARATE project/DB copy and private test storage; no production credentials or live files. Database name must end _test. Configure .env.testing with explicitly disposable DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD, DB_CONNECTION=mysql (or mariadb where supported), APP_ENV=testing, empty DB_URL, local test-only evidence storage. If your prior simulated fixture timestamps are future, use the same or later DEV_SIMULATED_DATE with existing DEV_PAYOUT_TESTING_ENABLED=true and explicitly add only the disposable _test database name to config/development.php in that clone. Otherwise DEV_SIMULATED_DATE empty. Clear cached config in this clone. Do not use migrate:fresh on shared databases. Use a previously migrated clone with the prepared fixture and correct encryption key for its synthetic accounts.

Prior integration tests consume fixture states on success; run individually. In the following shell examples replace all IDs. The separate XML only lists fixture suites, not unrelated tests that might reset a database. Each earlier test opts in via its own environment variable.

    EASYSAVE_TEST_RESERVATION=1 EASYSAVE_TEST_PAYOUT_ID=ID EASYSAVE_TEST_PROCESSOR_ID=ID php artisan test --configuration=phpunit.payout.xml --filter=PayoutReservationIntegrationTest

    EASYSAVE_TEST_DISBURSEMENT=1 EASYSAVE_TEST_PAYOUT_ID=ID EASYSAVE_TEST_PROCESSOR_ID=ID EASYSAVE_TEST_SOURCE_ACCOUNT_ID=ID php artisan test --configuration=phpunit.payout.xml --filter=PayoutDisbursementIntegrationTest

    EASYSAVE_TEST_SETTLEMENT=1 EASYSAVE_TEST_PAYOUT_ID=ID EASYSAVE_TEST_SETTLEMENT_OFFICER_ID=ID php artisan test --configuration=phpunit.payout.xml --filter=PayoutSettlementIntegrationTest

    EASYSAVE_TEST_REVERSAL=1 EASYSAVE_TEST_PAYOUT_ID=ID EASYSAVE_TEST_SETTLEMENT_OFFICER_ID=ID php artisan test --configuration=phpunit.payout.xml --filter=PayoutReversalIntegrationTest

    EASYSAVE_TEST_PAYOUT_MATCH=1 EASYSAVE_TEST_STATEMENT_TX_ID=ID EASYSAVE_TEST_SETTLEMENT_ENTRY_ID=ID EASYSAVE_TEST_MATCH_PROPOSER_ID=ID EASYSAVE_TEST_MATCH_VERIFIER_ID=ID EASYSAVE_TEST_RECONCILIATION_OFFICER_ID=ID php artisan test --configuration=phpunit.payout.xml --filter=PayoutExternalReconciliationTest

    EASYSAVE_TEST_MYSQL_LOCK=1 php artisan test --configuration=phpunit.payout.xml --filter=PayoutIntegrityLockTest

The lock test specifically requires the mysql driver (it skips unsupported drivers). The disbursement integration test ends in held status, so do not use that same fixture for the settlement test. For reversal test use Approved or eligible Prepared/Uncertain no-recorded fixture. For external match test use verified statement containing an unmatched settled debit; it consumes the match. Existing test source code defines required states.

After preparing all three scenarios and both reconciliation reports, optionally run the new read-only test (fixture IDs correspond to this disposable DB):

    EASYSAVE_TEST_CLOSEOUT=1 EASYSAVE_TEST_SETTLED_PAYOUT_ID=ID EASYSAVE_TEST_REVERSED_PAYOUT_ID=ID EASYSAVE_TEST_HELD_PAYOUT_ID=ID EASYSAVE_TEST_INTERNAL_RUN_ID=ID EASYSAVE_TEST_EXTERNAL_RUN_ID=ID php artisan test --configuration=phpunit.payout.xml --filter=PayoutCloseoutCommandTest

This checks the command and row counts, not every field; DB read-only transaction is the primary mutation guard. Save test output; a skipped fixture test is NOT a PASS.

## F. Sign-off and handover
- [ ] Baseline health/closeout checks pass.
- [ ] Three scenario checks pass.
- [ ] Required negative tests pass; any skipped cases recorded and revisited.
- [ ] No unexpected unresolved discrepancies in selected development records; deliberate held test isolated and documented.
- [ ] Preserve migration/file version and backup. Disable development simulation features when not actively testing; never use production with synthetic payouts.

Tested by: ______  Date: ______  Repo revision: ______
Outstanding defects/assumptions: ______
Decision: [ ] Accepted development baseline  [ ] Blocked pending corrections

Next work after acceptance: customer savings experience and admin operations, NOT more speculative financial engine work. Production payout enablement requires a separate provider-integrated release, verified outgoing evidence and returned-payment/uncertain-transfer recovery, actual provider reconciliation, operational/security/access controls, reliable backups and restore rehearsals, and applicable compliance review. This checklist is not a license, financial audit, or production attestation.
