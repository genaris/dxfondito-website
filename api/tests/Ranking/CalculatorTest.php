<?php

declare(strict_types=1);

namespace DxFondito\Tests\Ranking;

use DxFondito\Ranking\Calculator;
use DxFondito\Ranking\ContactRow;
use PHPUnit\Framework\TestCase;

final class CalculatorTest extends TestCase
{
    private const LEVELS = [5, 10, 15];

    private int $nextId = 1;

    public function testOnePointForEachReferenceAndTheListOfTheReferences(): void
    {
        $ranking = Calculator::ranking([
            $this->reference('LU2ABC', 'EFE-01'),
            $this->reference('LU2ABC', 'DPS-10'),
            $this->reference('LU2ABC', 'DPS-02'),
        ], self::LEVELS);

        self::assertSame(3, $ranking[0]['points']);
        // In the order of the series and the number. DPS and EFE add to the same total (R-PTS-3).
        self::assertSame(['DPS-02', 'DPS-10', 'EFE-01'], $ranking[0]['references']);
    }

    public function testASecondActivityOfAReferenceGivesNoSecondPoint(): void
    {
        // The query of the store is DISTINCT for each reference. The calculation also removes duplicates.
        $ranking = Calculator::ranking([
            $this->reference('LU2ABC', 'DPS-01'),
            $this->reference('LU2ABC', 'DPS-01'),
        ], self::LEVELS);

        self::assertSame(1, $ranking[0]['points']);
        self::assertSame(['DPS-01'], $ranking[0]['references']);
    }

    public function testEqualPointsGiveTheSamePositionInAlphabeticalOrder(): void
    {
        $ranking = Calculator::ranking([
            $this->reference('PY1A', 'DPS-01'),
            $this->reference('CX1A', 'DPS-01'),
            $this->reference('LU2ABC', 'DPS-01'),
            $this->reference('LU2ABC', 'DPS-02'),
            $this->reference('ZZ9Z', 'DPS-01'),
        ], self::LEVELS);

        self::assertSame(
            [[1, 'LU2ABC', 2], [2, 'CX1A', 1], [2, 'PY1A', 1], [2, 'ZZ9Z', 1]],
            array_map(static fn (array $row): array => [$row['position'], $row['callSign'], $row['points']], $ranking),
        );
    }

    public function testThePositionAfterATieSkipsTheSharedPositions(): void
    {
        $ranking = Calculator::ranking([
            $this->reference('AA1A', 'DPS-01'),
            $this->reference('AA1A', 'DPS-02'),
            $this->reference('BB1B', 'DPS-01'),
            $this->reference('BB1B', 'DPS-02'),
            $this->reference('CC1C', 'DPS-01'),
        ], self::LEVELS);

        self::assertSame([1, 1, 3], array_column($ranking, 'position'));
    }

    public function testGivesTheReachedLevels(): void
    {
        $references = [];
        for ($number = 1; $number <= 11; $number++) {
            $references[] = $this->reference('LU2ABC', sprintf('DPS-%02d', $number));
        }

        self::assertSame([5, 10], Calculator::ranking($references, self::LEVELS)[0]['levels']);
    }

    public function testTheFirstContactIsTheEarliestOfAllActivitiesOfTheReference(): void
    {
        $first = Calculator::firstContacts([
            $this->contact('LU2ABC', 'DPS-01', qsoAt: '2026-08-01 10:00:00', activityId: 2, operator: 'LU3OP'),
            $this->contact('LU2ABC', 'DPS-01', qsoAt: '2026-05-10 12:00:00', activityId: 1, operator: 'LU1OP'),
            $this->contact('LU2ABC', 'DPS-01', qsoAt: '2026-05-10 12:30:00', activityId: 1, operator: 'LU2OP'),
        ]);

        self::assertCount(1, $first);
        // R-OPR-4 and R-OPR-5a: the operator of the first contact.
        self::assertSame('LU1OP', $first[0]->operatorCallSign);
    }

    public function testTheLowerIdDecidesBetweenContactsAtTheSameTime(): void
    {
        $earlier = $this->contact('LU2ABC', 'DPS-01', operator: 'LU1OP');
        $later = $this->contact('LU2ABC', 'DPS-01', operator: 'LU2OP');

        self::assertSame('LU1OP', Calculator::firstContacts([$later, $earlier])[0]->operatorCallSign);
    }

    public function testEachSeasonHasItsOwnFirstContacts(): void
    {
        $first = Calculator::firstContacts([
            $this->contact('LU2ABC', 'DPS-01', season: 2026),
            $this->contact('LU2ABC', 'DPS-01', season: 2027),
        ]);

        self::assertCount(2, $first);
    }

    public function testTheCertificateDateIsTheStartDateOfTheActivityOfTheLastNecessaryPoint(): void
    {
        $first = [];
        $dates = ['2026-03-01', '2026-01-10', '2026-02-01', '2026-05-01', '2026-04-01', '2026-06-01'];
        foreach ($dates as $index => $date) {
            $first[] = $this->contact('LU2ABC', sprintf('DPS-%02d', $index + 1), startDate: $date);
        }

        // The fifth activity in the order of the start dates starts on 2026-05-01.
        self::assertSame([['points' => 5, 'date' => '2026-05-01']], Calculator::certificates($first, self::LEVELS));
    }

    public function testNoCertificateBelowTheFirstLevel(): void
    {
        self::assertSame([], Calculator::certificates([$this->contact('LU2ABC', 'DPS-01')], self::LEVELS));
    }

    public function testGivesThePointsForTheNextLevel(): void
    {
        self::assertSame(5, Calculator::pointsToNextLevel(0, self::LEVELS));
        self::assertSame(1, Calculator::pointsToNextLevel(9, self::LEVELS));
        self::assertSame(5, Calculator::pointsToNextLevel(10, self::LEVELS));
        self::assertNull(Calculator::pointsToNextLevel(15, self::LEVELS));
    }

    public function testTheActivityListHasAllContactsInTheOrderOfTime(): void
    {
        // A second contact with the same operator, and a contact with a different operator, have their own lines.
        $contacts = Calculator::activityContacts([
            $this->contact('PY1A', 'DPS-01', qsoAt: '2026-05-10 13:00:00', operator: 'LU2OP'),
            $this->contact('PY1A', 'DPS-01', qsoAt: '2026-05-10 12:00:00', operator: 'LU1OP'),
            $this->contact('CX1A', 'DPS-01', qsoAt: '2026-05-10 12:30:00', operator: 'LU2OP'),
            $this->contact('PY1A', 'DPS-01', qsoAt: '2026-05-10 14:00:00', operator: 'LU1OP', callSign: 'PY1A/P'),
        ]);

        self::assertSame(
            ['12:00 PY1A LU1OP', '12:30 CX1A LU2OP', '13:00 PY1A LU2OP', '14:00 PY1A/P LU1OP'],
            array_map(static fn (ContactRow $row): string => substr($row->qsoAt, 11, 5) . ' ' . $row->callSign . ' ' . $row->operatorCallSign, $contacts),
        );
        self::assertSame(2, Calculator::participantCount($contacts));
    }

    public function testANewParticipantHasTheFirstContactOfTheSeasonInTheActivity(): void
    {
        $firstQsos = [
            // PY1A was in activity 1 before. CX1A and LU2ABC are new in activity 2.
            ['callSign' => 'PY1A', 'activityId' => 1, 'qsoAt' => '2026-05-10 12:00:00'],
            ['callSign' => 'PY1A', 'activityId' => 2, 'qsoAt' => '2026-05-17 12:00:00'],
            ['callSign' => 'CX1A', 'activityId' => 2, 'qsoAt' => '2026-05-17 13:00:00'],
            ['callSign' => 'LU2ABC', 'activityId' => 2, 'qsoAt' => '2026-05-17 14:00:00'],
            // LU2ABC was in activity 3 later. The lines are in any order.
            ['callSign' => 'LU2ABC', 'activityId' => 3, 'qsoAt' => '2026-05-24 12:00:00'],
            // Two activities on the same day: the first contact gives the activity.
            ['callSign' => 'CX2B', 'activityId' => 4, 'qsoAt' => '2026-05-24 13:00:00'],
            ['callSign' => 'CX2B', 'activityId' => 3, 'qsoAt' => '2026-05-24 15:00:00'],
        ];

        self::assertSame(1, Calculator::newParticipantCount($firstQsos, 1));
        self::assertSame(2, Calculator::newParticipantCount($firstQsos, 2));
        self::assertSame(0, Calculator::newParticipantCount($firstQsos, 3));
        self::assertSame(1, Calculator::newParticipantCount($firstQsos, 4));
        self::assertSame(0, Calculator::newParticipantCount([], 1));
    }

    /**
     * @return array{callSign: string, referenceId: int, seriesCode: string, number: int}
     */
    public function testTheCallSignsOfTheContactsWithTheirNumberOfContacts(): void
    {
        $callSigns = Calculator::callSigns([
            $this->contact('LU2ABC', 'DPS-01'),
            $this->contact('LU2ABC', 'DPS-02', callSign: 'LU2ABC/D'),
            $this->contact('CX1AA', 'DPS-01'),
            $this->contact('LU2ABC', 'DPS-03'),
        ]);

        self::assertSame([
            ['callSign' => 'CX1AA', 'baseCallSign' => 'CX1AA', 'qsos' => 1],
            ['callSign' => 'LU2ABC', 'baseCallSign' => 'LU2ABC', 'qsos' => 2],
            ['callSign' => 'LU2ABC/D', 'baseCallSign' => 'LU2ABC', 'qsos' => 1],
        ], $callSigns);
    }

    public function testTheQsoRankingCountsAllContacts(): void
    {
        $rankings = Calculator::specialRankings([
            $this->tally('LU2ABC', 1, 1, qsos: 3),
            $this->tally('LU2ABC', 2, 1, qsos: 2),
            $this->tally('CX1AA', 1, 2, qsos: 5),
            $this->tally('LU9ABC', 1, 1, qsos: 1),
        ], []);

        self::assertSame([
            ['position' => 1, 'callSign' => 'CX1AA', 'count' => 5],
            ['position' => 1, 'callSign' => 'LU2ABC', 'count' => 5],
            ['position' => 3, 'callSign' => 'LU9ABC', 'count' => 1],
        ], $rankings['qsos']);
    }

    public function testAFullIsAContactWithAllOperatorsOfAnActivity(): void
    {
        $rankings = Calculator::specialRankings([
            // Activity 1 has three operators. LU2ABC contacted all of them, CX1AA only two.
            $this->tally('LU2ABC', 1, 1),
            $this->tally('LU2ABC', 1, 2),
            $this->tally('LU2ABC', 1, 3),
            $this->tally('CX1AA', 1, 1),
            $this->tally('CX1AA', 1, 2),
            // Activity 2 has two operators: two contacts are a full.
            $this->tally('LU2ABC', 2, 1),
            $this->tally('LU2ABC', 2, 2),
            $this->tally('CX1AA', 2, 1),
            $this->tally('CX1AA', 2, 2),
            // Activity 3 has one operator: no full.
            $this->tally('LU2ABC', 3, 1),
        ], []);

        self::assertSame([
            ['position' => 1, 'callSign' => 'LU2ABC', 'count' => 2],
            ['position' => 2, 'callSign' => 'CX1AA', 'count' => 1],
        ], $rankings['full']);
    }

    public function testTheFullOfAnOperatorOfTheActivityIsTheOtherOperators(): void
    {
        $rankings = Calculator::specialRankings([
            // LU1OP is operator 1 and contacted operators 2 and 3 of the same activity.
            $this->tally('CX1AA', 1, 1),
            $this->tally('LU1OP', 1, 2, operatorCallSign: 'LU2OP'),
            $this->tally('LU1OP', 1, 3, operatorCallSign: 'LU3OP'),
        ], []);

        self::assertSame([['position' => 1, 'callSign' => 'LU1OP', 'count' => 1]], $rankings['full']);
    }

    public function testAPokerIsAlsoAHattrick(): void
    {
        $tallies = [];
        // Activity 1: LU2ABC contacted four operators, CX1AA three. Activity 2: LU2ABC contacted three of five.
        foreach ([1, 2, 3, 4] as $operator) {
            $tallies[] = $this->tally('LU2ABC', 1, $operator);
        }
        foreach ([1, 2, 3] as $operator) {
            $tallies[] = $this->tally('CX1AA', 1, $operator);
            $tallies[] = $this->tally('LU2ABC', 2, $operator);
        }
        $tallies[] = $this->tally('LU9ABC', 2, 4);
        $tallies[] = $this->tally('LU9ABC', 2, 5);
        $rankings = Calculator::specialRankings($tallies, []);

        self::assertSame([['position' => 1, 'callSign' => 'LU2ABC', 'count' => 1]], $rankings['poker']);
        self::assertSame([
            ['position' => 1, 'callSign' => 'LU2ABC', 'count' => 2],
            ['position' => 2, 'callSign' => 'CX1AA', 'count' => 1],
        ], $rankings['hattrick']);
        // Activity 1 has four operators: the poker of LU2ABC is also a full.
        self::assertSame([['position' => 1, 'callSign' => 'LU2ABC', 'count' => 1]], $rankings['full']);
    }

    public function testTheQsosOfEachBand(): void
    {
        $rankings = Calculator::specialRankings([
            $this->tally('LU2ABC', 1, 1, band: '40m', qsos: 2),
            $this->tally('LU2ABC', 1, 2, band: '40m'),
            $this->tally('CX1AA', 1, 1, band: '2m'),
            $this->tally('CX1AA', 1, 1, band: '20m'),
            $this->tally('CX1AA', 1, 1, band: null),
        ], ['2m', '10m', '40m']);

        self::assertSame([
            ['band' => '2m', 'rows' => [['position' => 1, 'callSign' => 'CX1AA', 'count' => 1]]],
            ['band' => '10m', 'rows' => []],
            ['band' => '40m', 'rows' => [['position' => 1, 'callSign' => 'LU2ABC', 'count' => 3]]],
        ], $rankings['bands']);
        self::assertSame(3, $rankings['qsos'][0]['count']);
    }

    public function testTheQsosWithEachOperatorInAllBandsAndActivities(): void
    {
        $rankings = Calculator::specialRankings([
            $this->tally('LU2ABC', 1, 2, operatorCallSign: 'LU9OP', qsos: 2),
            $this->tally('LU2ABC', 2, 2, operatorCallSign: 'LU9OP', band: '2m'),
            $this->tally('CX1AA', 1, 2, operatorCallSign: 'LU9OP', qsos: 4),
            $this->tally('CX1AA', 1, 1, operatorCallSign: 'LU5OP'),
        ], []);

        self::assertSame([
            ['operator' => 'LU5OP', 'rows' => [['position' => 1, 'callSign' => 'CX1AA', 'count' => 1]]],
            ['operator' => 'LU9OP', 'rows' => [
                ['position' => 1, 'callSign' => 'CX1AA', 'count' => 4],
                ['position' => 2, 'callSign' => 'LU2ABC', 'count' => 3],
            ]],
        ], $rankings['operators']);
    }

    /**
     * @return array{callSign: string, activityId: int, operatorId: int, operatorCallSign: string, band: ?string, qsos: int}
     */
    private function tally(
        string $callSign,
        int $activityId,
        int $operatorId,
        ?string $operatorCallSign = null,
        ?string $band = '40m',
        int $qsos = 1,
    ): array {
        return [
            'callSign' => $callSign,
            'activityId' => $activityId,
            'operatorId' => $operatorId,
            'operatorCallSign' => $operatorCallSign ?? 'LU' . $operatorId . 'OP',
            'band' => $band,
            'qsos' => $qsos,
        ];
    }

    private function reference(string $callSign, string $code): array
    {
        [$series, $number] = explode('-', $code);

        return ['callSign' => $callSign, 'referenceId' => crc32($code), 'seriesCode' => $series, 'number' => (int) $number];
    }

    private function contact(
        string $base,
        string $reference,
        string $qsoAt = '2026-05-10 12:00:00',
        int $activityId = 1,
        int $season = 2026,
        string $startDate = '2026-05-10',
        string $operator = 'LU1OP',
        ?string $callSign = null,
    ): ContactRow {
        [$series] = explode('-', $reference);

        return new ContactRow(
            id: $this->nextId++,
            baseCallSign: $base,
            callSign: $callSign ?? $base,
            name: null,
            qsoAt: $qsoAt,
            frequency: '7.074',
            band: null,
            mode: 'SSB',
            activityId: $activityId,
            startDate: $startDate,
            season: $season,
            referenceId: crc32($reference),
            seriesCode: $series,
            referenceCode: $reference,
            referenceName: 'Name of ' . $reference,
            operatorCallSign: $operator,
        );
    }
}
