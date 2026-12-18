<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Personal free text is encrypted at rest with the app key (Laravel's
 * `encrypted` casts on the models): the delivery address and notes of an
 * order, item notes, a saved address's street and directions, and rating
 * comments. None of them is ever searched or joined on.
 *
 * Phone numbers stay in clear text on purpose: sign-in, WhatsApp and
 * customer lookups find people by phone, so the phone is a lookup key.
 *
 * Ciphertext is longer than the text, so the columns become `text`; rows
 * already stored are encrypted in place. `down()` decrypts them and restores
 * the original column types (longer values are cut to fit).
 *
 * Rotating APP_KEY: put the old key in APP_PREVIOUS_KEYS so these values
 * stay readable.
 */
return new class extends Migration
{
    /**
     * table => [column => [original type, original length (null: not a string)]]
     *
     * @var array<string, array<string, array{0: 'json'|'string', 1: int|null}>>
     */
    private const COLUMNS = [
        'orders' => ['delivery_address' => ['json', null], 'notes' => ['string', 500]],
        'order_items' => ['notes' => ['string', 200]],
        'addresses' => ['street' => ['string', 255], 'directions' => ['string', 500]],
        'ratings' => ['comment' => ['string', 500]],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns): void {
                foreach (array_keys($columns) as $column) {
                    $blueprint->text($column)->nullable()->change();
                }
            });

            $this->rewrite($table, array_keys($columns), fn (string $value): string => Crypt::encryptString($value));
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $this->rewrite($table, array_keys($columns), function (string $value, string $column) use ($columns): string {
                $plain = Crypt::decryptString($value);
                $length = $columns[$column][1];

                return $length === null ? $plain : mb_substr($plain, 0, $length);
            });

            foreach ($columns as $column => [$type, $length]) {
                if ($type === 'json' && DB::getDriverName() === 'pgsql') {
                    DB::statement(sprintf('ALTER TABLE %s ALTER COLUMN %s TYPE json USING %s::json', $table, $column, $column));

                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($column, $type, $length): void {
                    $type === 'json'
                        ? $blueprint->json($column)->nullable()->change()
                        : $blueprint->string($column, (int) $length)->nullable()->change();
                });
            }
        }
    }

    /**
     * @param  list<string>  $columns
     * @param  callable(string, string): string  $transform  (value, column) => new value
     */
    private function rewrite(string $table, array $columns, callable $transform): void
    {
        DB::table($table)->select(['id', ...$columns])->chunkById(500, function ($rows) use ($table, $columns, $transform): void {
            foreach ($rows as $row) {
                $changes = [];
                foreach ($columns as $column) {
                    $value = $row->{$column};
                    if (is_string($value) && $value !== '') {
                        $changes[$column] = $transform($value, $column);
                    }
                }
                if ($changes !== []) {
                    DB::table($table)->where('id', $row->id)->update($changes);
                }
            }
        });
    }
};
