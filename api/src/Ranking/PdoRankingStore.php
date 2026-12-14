<?php

declare(strict_types=1);

namespace DxFondito\Ranking;

use Closure;
use DxFondito\Activities\Reference;
use DxFondito\CallSign;
use DxFondito\Live\Band;
use DxFondito\Logs\Frequency;
use PDO;

final class PdoRankingStore implements RankingStore
{
    private const SELECT = 'SELECT c.id, c.base_call_sign, c.call_sign, c.name, c.qso_at, c.frequency, c.band, c.mode, c.rst_sent,
            a.id AS activity_id, a.start_date, a.season, r.id AS reference_id, r.number, r.name AS reference_name,
            s.code AS series_code, u.id AS operator_id,
            COALESCE(c.station_call_sign, u.call_sign) AS operator_call_sign
        FROM contacts c
        JOIN activities a ON a.id = c.activity_id
        JOIN refs r ON r.id = a.reference_id
        JOIN series s ON s.id = r.series_id
        JOIN logs l ON l.id = c.log_id
        JOIN users u ON u.id = l.operator_id';

    /**
     * @param Closure(): PDO $pdo
     */
    public function __construct(private readonly Closure $pdo)
    {
    }

    public function levels(): array
    {
        return array_map('intval', ($this->pdo)()->query('SELECT points FROM certificate_levels ORDER BY points')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function seasonReferences(int $season): array
    {
        // The index activities_season gives the activities of the season. The index contacts_activity_call
        // gives the base call signs of each activity without a read of the contact lines.
        $statement = ($this->pdo)()->prepare(
            'SELECT DISTINCT c.base_call_sign, a.reference_id, s.code, r.number
             FROM activities a
             JOIN contacts c ON c.activity_id = a.id
             JOIN refs r ON r.id = a.reference_id
             JOIN series s ON s.id = r.series_id
             WHERE a.season = ?'
        );
        $statement->execute([$season]);

        return array_map(
            static fn (array $row): array => [
                'callSign' => $row['base_call_sign'],
                'referenceId' => (int) $row['reference_id'],
                'seriesCode' => $row['code'],
                'number' => (int) $row['number'],
            ],
            $statement->fetchAll(),
        );
    }

    public function seasonFirstQsos(int $season): array
    {
        // The index contacts_activity_call has the base call sign and the time: no read of the contact lines.
        $statement = ($this->pdo)()->prepare(
            'SELECT c.base_call_sign, c.activity_id, MIN(c.qso_at) AS qso_at
             FROM activities a
             JOIN contacts c ON c.activity_id = a.id
             WHERE a.season = ?
             GROUP BY c.base_call_sign, c.activity_id'
        );
        $statement->execute([$season]);

        return array_map(
            static fn (array $row): array => [
                'callSign' => $row['base_call_sign'],
                'activityId' => (int) $row['activity_id'],
                'qsoAt' => $row['qso_at'],
            ],
            $statement->fetchAll(),
        );
    }

    public function seasonTallies(int $season): array
    {
        // A record with only a FREQ field has no band: the frequency gives it. The other lines need no frequency,
        // thus one line for each band, not for each frequency.
        $statement = ($this->pdo)()->prepare(
            'SELECT c.base_call_sign, c.activity_id, l.operator_id, u.call_sign AS operator_call_sign, c.band,
                    CASE WHEN c.band IS NULL THEN c.frequency END AS band_frequency, COUNT(*) AS qsos
             FROM activities a
             JOIN contacts c ON c.activity_id = a.id
             JOIN logs l ON l.id = c.log_id
             JOIN users u ON u.id = l.operator_id
             WHERE a.season = ?
             GROUP BY c.base_call_sign, c.activity_id, l.operator_id, u.call_sign, c.band, band_frequency'
        );
        $statement->execute([$season]);

        return array_map(
            static fn (array $row): array => [
                'callSign' => $row['base_call_sign'],
                'activityId' => (int) $row['activity_id'],
                'operatorId' => (int) $row['operator_id'],
                'operatorCallSign' => CallSign::base($row['operator_call_sign']),
                'band' => $row['band'] ?? ($row['band_frequency'] === null ? null : Band::of($row['band_frequency'])),
                'qsos' => (int) $row['qsos'],
            ],
            $statement->fetchAll(),
        );
    }

    public function byParticipant(string $baseCallSign): array
    {
        return $this->rows(self::SELECT . ' WHERE c.base_call_sign = ?', [$baseCallSign]);
    }

    public function byActivity(int $activityId): array
    {
        return $this->rows(self::SELECT . ' WHERE c.activity_id = ?', [$activityId]);
    }

    public function bySeason(int $season): array
    {
        return $this->rows(self::SELECT . ' WHERE a.season = ?', [$season]);
    }

    /**
     * @param list<mixed> $params
     * @return list<ContactRow>
     */
    private function rows(string $sql, array $params): array
    {
        $statement = ($this->pdo)()->prepare($sql);
        $statement->execute($params);

        return array_map(
            static fn (array $row): ContactRow => new ContactRow(
                id: (int) $row['id'],
                baseCallSign: $row['base_call_sign'],
                callSign: $row['call_sign'],
                name: $row['name'],
                qsoAt: $row['qso_at'],
                frequency: $row['frequency'] === null ? null : Frequency::text($row['frequency']),
                band: $row['band'],
                mode: $row['mode'],
                activityId: (int) $row['activity_id'],
                startDate: $row['start_date'],
                season: (int) $row['season'],
                referenceId: (int) $row['reference_id'],
                seriesCode: $row['series_code'],
                referenceCode: Reference::code($row['series_code'], (int) $row['number']),
                referenceName: $row['reference_name'],
                operatorCallSign: $row['operator_call_sign'],
                operatorId: (int) $row['operator_id'],
                rstSent: $row['rst_sent'],
            ),
            $statement->fetchAll(),
        );
    }
}
