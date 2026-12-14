<?php

declare(strict_types=1);

namespace DxFondito\Ranking;

interface RankingStore
{
    /**
     * @return list<int> The certificate levels, such as [5, 10, 15].
     */
    public function levels(): array;

    /**
     * The references where each participant has one or more contacts in the season.
     * One line for each participant and reference, not for each contact. Thus the ranking reads few lines.
     *
     * @return list<array{callSign: string, referenceId: int, seriesCode: string, number: int}>
     */
    public function seasonReferences(int $season): array;

    /**
     * The time of the first contact of each participant in each activity of the season.
     * One line for each participant and activity, not for each contact.
     *
     * @return list<array{callSign: string, activityId: int, qsoAt: string}>
     */
    public function seasonFirstQsos(int $season): array;

    /**
     * The number of contacts of each participant with each operator in each activity of the season, for each band.
     * One line for each participant, activity, operator and band, not for each contact (FR-PUB-16).
     * `operatorCallSign` is the base call sign of the account of the operator. `band` is null out of the bands.
     *
     * @return list<array{callSign: string, activityId: int, operatorId: int, operatorCallSign: string, band: ?string, qsos: int}>
     */
    public function seasonTallies(int $season): array;

    /**
     * @return list<ContactRow> The contacts of one participant in all seasons.
     */
    public function byParticipant(string $baseCallSign): array;

    /**
     * @return list<ContactRow>
     */
    public function byActivity(int $activityId): array;

    /**
     * All contacts of the activities of a season, for the certificates of all participants (FR-MAIL-12).
     *
     * @return list<ContactRow>
     */
    public function bySeason(int $season): array;
}
