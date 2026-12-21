<?php

namespace App\Domain\Orders\Board;

/**
 * What BranchBoard read for one branch: its orders in their status groups
 * (each a card's worth of fields), today's numbers and the branch's state.
 */
final readonly class BoardSnapshot
{
    /**
     * @param  array<string, list<array<string, mixed>>>  $groups  group key => cards
     * @param  array{key: string, label: string, note: string|null}  $state
     */
    public function __construct(
        public array $groups,
        public int $ordersToday,
        public string $revenue,
        public int $live,
        public int $waiting,
        public int $late,
        public int $delivered,
        public int $cancelled,
        public ?int $avgAcceptSeconds,
        public array $state,
    ) {}

    /** How many orders sit in [$group]. */
    public function count(string $group): int
    {
        return count($this->groups[$group] ?? []);
    }

    /**
     * Every late card, the longest-waiting first.
     *
     * @return list<array<string, mixed>>
     */
    public function lateCards(): array
    {
        $cards = [];
        foreach (BranchBoard::LIVE as $group) {
            foreach ($this->groups[$group] as $card) {
                if ($card['late'] === true) {
                    $cards[] = $card;
                }
            }
        }
        usort($cards, fn (array $a, array $b): int => $b['since_seconds'] <=> $a['since_seconds']);

        return $cards;
    }
}
