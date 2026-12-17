<?php

namespace App\Domain\Simulation;

use Illuminate\Database\DatabaseTransactionRecord;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Support\Collection;

/**
 * Transaction bookkeeping inside a rollback sandbox: the sandbox transaction
 * (and anything around it) is invisible to after-commit callbacks, so
 * events and jobs marked "after commit" fire when the code under test
 * commits its own transaction, exactly as they would without the sandbox.
 * The same trick Laravel's RefreshDatabase uses for the test transaction.
 */
final class SandboxTransactionsManager extends DatabaseTransactionsManager
{
    /**
     * @param  int  $baseLevel  the connection's transaction level inside the sandbox
     */
    public function __construct(private readonly int $baseLevel)
    {
        parent::__construct();
    }

    /**
     * @return Collection<int, DatabaseTransactionRecord>
     */
    public function callbackApplicableTransactions()
    {
        return $this->pendingTransactions
            ->filter(fn (DatabaseTransactionRecord $transaction) => $transaction->level > $this->baseLevel)
            ->values();
    }

    public function afterCommitCallbacksShouldBeExecuted($level)
    {
        return $level === $this->baseLevel;
    }
}
