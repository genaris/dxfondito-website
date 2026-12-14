<?php

declare(strict_types=1);

namespace DxFondito\Ranking;

use DxFondito\Activities\Reference;

/**
 * The calculations of section 4 of the system design. The API calculates the points, the positions
 * and the certificates from the contacts for each request (section 3.2). Nothing is stored.
 */
final class Calculator
{
    /**
     * The first contact of each participant with each reference in each season (R-OPR-3, section 4.3).
     * The contacts of all activities of the reference in the season count.
     *
     * @param iterable<ContactRow> $contacts
     * @return list<ContactRow> In the order of the base call sign, the season and the reference.
     */
    public static function firstContacts(iterable $contacts): array
    {
        $first = [];
        foreach ($contacts as $contact) {
            $key = $contact->baseCallSign . '|' . $contact->season . '|' . $contact->referenceId;
            if (!isset($first[$key]) || $contact->isBefore($first[$key])) {
                $first[$key] = $contact;
            }
        }
        ksort($first, SORT_STRING);

        return array_values($first);
    }

    /**
     * The ranking of one season (FR-PUB-2 to FR-PUB-5, R-PTS-1 to R-PTS-3).
     * One point for each reference with a contact. Equal points give the same position (1, 1, 3).
     * Each line has the codes of the references of the participant (D-25).
     *
     * @param iterable<array{callSign: string, referenceId: int, seriesCode: string, number: int}> $references
     *   The references of each participant in the season.
     * @param list<int> $levels The certificate levels, such as [5, 10, 15].
     * @return list<array{position: int, callSign: string, points: int, references: list<string>, levels: list<int>}>
     */
    public static function ranking(iterable $references, array $levels): array
    {
        $participants = [];
        foreach ($references as $item) {
            // The key removes a second activity of the same reference (R-PTS-2a).
            $participants[$item['callSign']][$item['referenceId']] = [$item['seriesCode'], $item['number']];
        }

        $rows = [];
        foreach ($participants as $callSign => $codes) {
            sort($codes);
            $rows[] = [
                'callSign' => (string) $callSign,
                'points' => count($codes),
                'references' => array_map(static fn (array $code): string => Reference::code($code[0], $code[1]), $codes),
            ];
        }

        return array_map(
            static fn (array $row): array => $row + [
                'levels' => array_values(array_filter($levels, static fn (int $level): bool => $row['points'] >= $level)),
            ],
            self::positions($rows, 'points'),
        );
    }

    /** The minimum number of operators of an activity for a full (FR-PUB-16b). */
    public const FULL_OPERATORS = 2;

    /** The operators of a hattrick and of a poker: this number of operators or more (FR-PUB-16c). */
    public const HATTRICK_OPERATORS = 3;
    public const POKER_OPERATORS = 4;

    /** The bands of the rankings of QSOs for each band (FR-PUB-16d). */
    public const RANKING_BANDS = ['2m', '10m', '40m'];

    /**
     * The special rankings of one season (FR-PUB-16): all QSOs, fulls, pokers, hattricks, QSOs for each band and
     * QSOs with each operator.
     * Each ranking has only the participants with a count. Equal counts give the same position, as the ranking.
     *
     * @param iterable<array{callSign: string, activityId: int, operatorId: int, operatorCallSign: string, band: ?string, qsos: int}> $tallies
     * @param list<string> $bands
     * @return array{qsos: list<array{position: int, callSign: string, count: int}>, full: list<array{position: int, callSign: string, count: int}>, poker: list<array{position: int, callSign: string, count: int}>, hattrick: list<array{position: int, callSign: string, count: int}>, bands: list<array{band: string, rows: list<array{position: int, callSign: string, count: int}>}>, operators: list<array{operator: string, rows: list<array{position: int, callSign: string, count: int}>}>}
     */
    public static function specialRankings(iterable $tallies, array $bands): array
    {
        $qsos = [];
        $bandQsos = array_fill_keys($bands, []);
        // The QSOs of each participant with each operator, in all bands and activities (FR-PUB-16f).
        $operatorQsos = [];
        $operatorCallSigns = [];
        // The operators of each activity: the operators with a contact in it (FR-ACT-2a).
        $activityOperators = [];
        // The operators that each participant contacted in each activity.
        $contacted = [];
        foreach ($tallies as $tally) {
            $callSign = $tally['callSign'];
            $qsos[$callSign] = ($qsos[$callSign] ?? 0) + $tally['qsos'];
            if ($tally['band'] !== null && isset($bandQsos[$tally['band']])) {
                $bandQsos[$tally['band']][$callSign] = ($bandQsos[$tally['band']][$callSign] ?? 0) + $tally['qsos'];
            }
            $operatorQsos[$tally['operatorId']][$callSign] = ($operatorQsos[$tally['operatorId']][$callSign] ?? 0) + $tally['qsos'];
            $operatorCallSigns[$tally['operatorId']] = $tally['operatorCallSign'];
            $activityOperators[$tally['activityId']][$tally['operatorId']] = $tally['operatorCallSign'];
            $contacted[$callSign][$tally['activityId']][$tally['operatorId']] = true;
        }

        $full = [];
        $poker = [];
        $hattrick = [];
        foreach ($contacted as $callSign => $activities) {
            $callSign = (string) $callSign;
            foreach ($activities as $activityId => $operators) {
                $operatorCount = count($operators);
                if ($operatorCount >= self::HATTRICK_OPERATORS) {
                    $hattrick[$callSign] = ($hattrick[$callSign] ?? 0) + 1;
                }
                if ($operatorCount >= self::POKER_OPERATORS) {
                    $poker[$callSign] = ($poker[$callSign] ?? 0) + 1;
                }
                $all = $activityOperators[$activityId];
                if (count($all) < self::FULL_OPERATORS) {
                    continue;
                }
                // An operator of the activity has no contact with the same station: the full is the other operators.
                $others = array_filter($all, static fn (string $operator): bool => $operator !== $callSign);
                if ($others !== [] && array_diff_key($others, $operators) === []) {
                    $full[$callSign] = ($full[$callSign] ?? 0) + 1;
                }
            }
        }

        return [
            'qsos' => self::countRanking($qsos),
            'full' => self::countRanking($full),
            'poker' => self::countRanking($poker),
            'hattrick' => self::countRanking($hattrick),
            'bands' => array_map(
                static fn (string $band): array => ['band' => $band, 'rows' => self::countRanking($bandQsos[$band])],
                $bands,
            ),
            // The operators in alphabetical order.
            'operators' => array_map(
                static fn (int $operatorId): array => [
                    'operator' => $operatorCallSigns[$operatorId],
                    'rows' => self::countRanking($operatorQsos[$operatorId]),
                ],
                array_keys(self::sortedByValue($operatorCallSigns)),
            ),
        ];
    }

    /**
     * @param array<int, string> $values
     * @return array<int, string> The same keys, in the order of the values.
     */
    private static function sortedByValue(array $values): array
    {
        asort($values, SORT_STRING);

        return $values;
    }

    /**
     * @param array<string, int> $counts The count of each call sign.
     * @return list<array{position: int, callSign: string, count: int}>
     */
    private static function countRanking(array $counts): array
    {
        $rows = [];
        foreach ($counts as $callSign => $count) {
            $rows[] = ['callSign' => (string) $callSign, 'count' => $count];
        }

        return self::positions($rows, 'count');
    }

    /**
     * The lines in the order of the value, from high to low, each with its position. Equal values: alphabetical
     * order and the same position. The next position skips the shared positions: 1, 1, 3 (FR-PUB-5).
     *
     * @template T of array{callSign: string}
     * @param list<T> $rows
     * @return list<array<string, mixed>>
     */
    private static function positions(array $rows, string $field): array
    {
        usort($rows, static fn (array $a, array $b): int => [$b[$field], $a['callSign']] <=> [$a[$field], $b['callSign']]);

        $position = 0;
        $previous = null;
        foreach ($rows as $index => $row) {
            if ($row[$field] !== $previous) {
                $position = $index + 1;
                $previous = $row[$field];
            }
            $rows[$index] = ['position' => $position] + $row;
        }

        return $rows;
    }

    /**
     * The certificates of one participant in one season (R-CER-1 to R-CER-5, section 4.4).
     *
     * @param list<ContactRow> $firstContacts The first contacts of the participant in the season.
     * @param list<int> $levels
     * @return list<array{points: int, date: string}> The available certificates, each with its date.
     */
    public static function certificates(array $firstContacts, array $levels): array
    {
        // The activity of each first contact gave a point. The list is in the order of the start dates.
        $dates = array_map(static fn (ContactRow $contact): string => $contact->startDate, $firstContacts);
        sort($dates, SORT_STRING);

        $certificates = [];
        foreach ($levels as $level) {
            if (count($dates) >= $level) {
                // The date of the activity that gave the last necessary point (R-CER-5).
                $certificates[] = ['points' => $level, 'date' => $dates[$level - 1]];
            }
        }

        return $certificates;
    }

    /**
     * The points necessary for the next level, or null after the highest level (FR-PUB-8b).
     *
     * @param list<int> $levels
     */
    public static function pointsToNextLevel(int $points, array $levels): ?int
    {
        foreach ($levels as $level) {
            if ($level > $points) {
                return $level - $points;
            }
        }

        return null;
    }

    /**
     * All contacts of one activity, in the order of time (FR-PUB-15). A participant with more than one contact,
     * with the same operator or with different operators, has a line for each contact.
     *
     * @param iterable<ContactRow> $contacts The contacts of the activity.
     * @return list<ContactRow>
     */
    public static function activityContacts(iterable $contacts): array
    {
        $list = [...$contacts];
        usort($list, static fn (ContactRow $a, ContactRow $b): int => [$a->qsoAt, $a->id] <=> [$b->qsoAt, $b->id]);

        return $list;
    }

    /**
     * The number of participants: the different base call signs (FR-PUB-14a).
     *
     * @param list<ContactRow> $contacts
     */
    public static function participantCount(array $contacts): int
    {
        return count(array_unique(array_map(static fn (ContactRow $contact): string => $contact->baseCallSign, $contacts)));
    }

    /**
     * The number of new participants of an activity: their first contact of the season is in this activity
     * (FR-PUB-14a). Two activities with the same time of the first contact: the lower activity id.
     *
     * @param iterable<array{callSign: string, activityId: int, qsoAt: string}> $firstQsos
     *   The first contact of each participant in each activity of the season.
     */
    public static function newParticipantCount(iterable $firstQsos, int $activityId): int
    {
        $first = [];
        foreach ($firstQsos as $item) {
            $key = $item['callSign'];
            if (!isset($first[$key]) || [$item['qsoAt'], $item['activityId']] < [$first[$key]['qsoAt'], $first[$key]['activityId']]) {
                $first[$key] = $item;
            }
        }

        return count(array_filter($first, static fn (array $item): bool => $item['activityId'] === $activityId));
    }

    /**
     * Each call sign of the contacts, as in the log, with its number of contacts. The browser finds the province or
     * the country of each call sign for the statistics.
     *
     * @param iterable<ContactRow> $contacts
     * @return list<array{callSign: string, baseCallSign: string, qsos: int}> In the order of the call signs.
     */
    public static function callSigns(iterable $contacts): array
    {
        $byCall = [];
        foreach ($contacts as $contact) {
            $byCall[$contact->callSign] ??= ['callSign' => $contact->callSign, 'baseCallSign' => $contact->baseCallSign, 'qsos' => 0];
            $byCall[$contact->callSign]['qsos']++;
        }
        ksort($byCall, SORT_STRING);

        return array_values($byCall);
    }
}
