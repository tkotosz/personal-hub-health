<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use Closure;
use PDO;
use RuntimeException;
use Throwable;

/** Work done all or none: in a transaction of its own, or in the one that is open. */
final readonly class Transaction
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param Closure(): mixed $work what it gives is not used
     * @throws RuntimeException the work failed, and nothing of it is kept
     */
    public function run(Closure $work, string $failure): void
    {
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $work();
            if ($own) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($own) {
                $this->rollBack();
            }
            throw new RuntimeException("$failure: {$exception->getMessage()}", 0, $exception);
        }
    }

    /** beginTransaction may have failed: then none is open. */
    private function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
