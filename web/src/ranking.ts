import { apiGet } from './api.ts'

export interface RankingRow {
  position: number
  callSign: string
  points: number
  /** The codes of the references with a contact, such as ['DPS-01', 'EFE-03'] (D-25). */
  references: string[]
  /** The reached certificate levels, such as [5, 10]. */
  levels: number[]
}

export interface Ranking {
  season: number
  levels: number[]
  /** The levels with a certificate template in the season (FR-CER-7). */
  certificateLevels: number[]
  rows: RankingRow[]
}

/** A line of a special ranking (FR-PUB-16): the count of QSOs, fulls, pokers or hattricks. */
export interface SpecialRow {
  position: number
  callSign: string
  count: number
}

/** The special rankings of a season (FR-PUB-16). Each ranking has only the participants with a count. */
export interface SpecialRankings {
  season: number
  qsos: SpecialRow[]
  /** The participant contacted all operators of an activity with two or more operators. */
  full: SpecialRow[]
  /** The participant contacted four or more operators of an activity. */
  poker: SpecialRow[]
  /** The participant contacted three or more operators of an activity. */
  hattrick: SpecialRow[]
  /** The QSOs of each band, such as '40m'. */
  bands: { band: string; rows: SpecialRow[] }[]
  /** The QSOs with each operator of the season, in all bands and activities. The operators in alphabetical order. */
  operators: { operator: string; rows: SpecialRow[] }[]
}

/** A contact of a participant. Each contact has its QSL card (D-27). */
export interface ParticipantContact {
  id: number
  referenceId: number
  reference: string
  referenceName: string
  activityId: number
  /** The call sign as the log gives it, such as LU1ABC/P. */
  callSign: string
  qsoAt: string
  frequency: string | null
  band: string | null
  mode: string
  operator: string
  /** True for the first contact with the reference in the season: the contact that gave the point (R-PTS-1). */
  point: boolean
  /** True if the operator of the contact has a QSL card template for its activity (FR-QSL-9, FR-QSL-11). */
  qsl: boolean
}

export interface ParticipantSeason {
  season: number
  points: number
  /** Only for the current season (FR-PUB-8b). Null after the highest level. */
  pointsToNextLevel: number | null
  /** All contacts of the season, in the order of time. */
  contacts: ParticipantContact[]
  /** The reached certificates. `available` is false without a template of the level in the season (FR-CER-7). */
  certificates: { points: number; date: string; available: boolean }[]
}

export interface Participant {
  callSign: string
  current: number
  levels: number[]
  seasons: ParticipantSeason[]
}

export function readRanking(season: number): Promise<Ranking> {
  return apiGet<Ranking>(`/seasons/${season}/ranking`)
}

export function readSpecialRankings(season: number): Promise<SpecialRankings> {
  return apiGet<SpecialRankings>(`/seasons/${season}/special-rankings`)
}

/** The text of a band for a visitor, such as '40 m' for '40m'. */
export function bandName(band: string): string {
  return band.replace(/^([\d.]+)(c?m)$/, '$1 $2')
}

export function readParticipant(callSign: string): Promise<Participant> {
  return apiGet<Participant>(`/participants/${callSign}`)
}

/**
 * The text of a search, as the API stores call signs: uppercase letters, no spaces.
 */
export function normalizeSearch(text: string): string {
  return text.toUpperCase().replace(/\s+/g, '')
}

/**
 * The lines with the search text in the call sign (FR-PUB-6). The lines keep their positions.
 */
export function searchRanking(rows: RankingRow[], text: string): RankingRow[] {
  const search = normalizeSearch(text)
  return search === '' ? rows : rows.filter((row) => row.callSign.includes(search))
}

/**
 * The base call sign: the longest part between the / characters (system design, section 4.1).
 */
export function baseCallSign(callSign: string): string {
  return normalizeSearch(callSign)
    .split('/')
    .reduce((longest, part) => (part.length > longest.length ? part : longest), '')
}
