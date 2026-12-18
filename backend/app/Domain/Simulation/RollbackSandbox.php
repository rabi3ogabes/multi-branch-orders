<?php

namespace App\Domain\Simulation;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DatabaseTransactionsManager;

/**
 * Runs a closure inside a database transaction that is always rolled back,
 * while the code inside behaves as if it were committing for real: its own
 * transactions commit (as savepoints) and after-commit events and jobs
 * still fire (SandboxTransactionsManager). Works on SQLite and PostgreSQL,
 * and inside a test's RefreshDatabase transaction.
 */
final class RollbackSandbox
{
    public function __construct(
        private readonly Application $app,
        private readonly DatabaseManager $db,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function run(Closure $work): mixed
    {
        $connection = $this->db->connection();
        /** @var DatabaseTransactionsManager|null $previous */
        $previous = $this->app->bound('db.transactions') ? $this->app->make('db.transactions') : null;

        $base = $connection->transactionLevel() + 1;
        $manager = new SandboxTransactionsManager($base);
        $connection->setTransactionManager($manager);
        $this->app->instance('db.transactions', $manager);
        $connection->beginTransaction();

        try {
            return $work();
        } finally {
            // The sandbox, and anything the work left open inside it, goes.
            while ($connection->transactionLevel() >= $base) {
                $connection->rollBack();
            }
            if ($previous !== null) {
                $connection->setTransactionManager($previous);
                $this->app->instance('db.transactions', $previous);
            }
        }
    }
}
