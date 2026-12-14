import { useEffect, useState } from 'react'
import { readSeasons } from '../activities.ts'
import type { Seasons } from '../activities.ts'
import { certificateFileName, certificateUrl } from '../certificates.ts'
import { Pagination } from '../components/Pagination.tsx'
import { SpecialRankings, SPECIALS_ID } from '../components/SpecialRankings.tsx'
import { pageItems } from '../pagination.ts'
import { levelClass, levelName } from '../program.ts'
import { readRanking, readSpecialRankings, searchRanking } from '../ranking.ts'
import type { Ranking, SpecialRankings as Specials } from '../ranking.ts'
import { href, navigate } from '../router.ts'
import { SeasonSelect } from '../SeasonSelect.tsx'
import { usePagination } from '../usePagination.ts'

type State = { kind: 'loading' } | { kind: 'ready'; ranking: Ranking } | { kind: 'error' }

/**
 * The ranking of a season (FR-PUB-1 to FR-PUB-7), and below it the special rankings (FR-PUB-16).
 * Without a season in the path, the current season.
 */
export function RankingPage({ season }: { season: number | null }) {
  const [seasons, setSeasons] = useState<Seasons | null>(null)
  const [state, setState] = useState<State>({ kind: 'loading' })
  // The special rankings are not necessary for the ranking: without them, the page shows only the ranking.
  const [specials, setSpecials] = useState<Specials | null>(null)
  const [search, setSearch] = useState('')
  const selected = season ?? seasons?.current ?? null

  useEffect(() => {
    readSeasons()
      .then(setSeasons)
      .catch(() => setState({ kind: 'error' }))
  }, [])

  useEffect(() => {
    if (selected === null) return
    // The page has a new instance for each season in the path. Thus the first state is 'loading'.
    let active = true
    readRanking(selected)
      .then((ranking) => {
        if (active) setState({ kind: 'ready', ranking })
      })
      .catch(() => {
        if (active) setState({ kind: 'error' })
      })
    readSpecialRankings(selected)
      .then((result) => {
        if (active) setSpecials(result)
      })
      .catch(() => {})
    return () => {
      active = false
    }
  }, [selected])

  const options =
    seasons && selected !== null && !seasons.seasons.includes(selected)
      ? [selected, ...seasons.seasons]
      : (seasons?.seasons ?? [])

  const showSpecials = state.kind === 'ready' && state.ranking.rows.length > 0 && specials !== null

  return (
    <>
      {showSpecials && (
        <button
          type="button"
          className="specials-banner"
          onClick={() => document.getElementById(SPECIALS_ID)?.scrollIntoView({ behavior: 'smooth', block: 'start' })}
        >
          <span>
            <strong>Hattricks, pokers, fulls:</strong> premios especiales y curiosidades de la temporada{' '}
            {specials.season}
          </span>
          <span aria-hidden="true">↓</span>
        </button>
      )}
      <div className="title-row">
        <h2>Ranking {selected ?? ''}</h2>
        {state.kind === 'ready' && state.ranking.rows.length > 0 && (
          <span className="hint">{state.ranking.rows.length} participantes</span>
        )}
        {selected !== null && options.length > 0 && (
          <SeasonSelect seasons={options} value={selected} onChange={(value) => navigate(`/temporada/${value}`)} />
        )}
      </div>
      {state.kind === 'loading' && <p>Cargando…</p>}
      {state.kind === 'error' && <p className="error">No se pudo leer el ranking.</p>}
      {state.kind === 'ready' && state.ranking.rows.length === 0 && (
        <p>La temporada {state.ranking.season} todavía no tiene contactos.</p>
      )}
      {state.kind === 'ready' && state.ranking.rows.length > 0 && (
        <RankingTable ranking={state.ranking} search={search} onSearch={setSearch} />
      )}
      {showSpecials && <SpecialRankings rankings={specials} />}
    </>
  )
}

function RankingTable({
  ranking,
  search,
  onSearch,
}: {
  ranking: Ranking
  search: string
  onSearch: (text: string) => void
}) {
  const rows = searchRanking(ranking.rows, search)
  // The ranking starts with 50 lines on each page: the special rankings are below it.
  const { page, size, top, goTo, changeSize, reset } = usePagination({ remember: false })
  return (
    <>
      <label className="inline-field search">
        Buscar indicativo{' '}
        <input
          type="search"
          value={search}
          onChange={(event) => {
            onSearch(event.target.value)
            reset()
          }}
          placeholder="LU1ABC"
        />
      </label>
      <div className="table-scroll" ref={top}>
        <table className="table ranking">
          <thead>
            <tr>
              <th className="number">Pos.</th>
              <th>Indicativo</th>
              <th className="number">Puntos</th>
              {ranking.levels.map((level) => (
                <th key={level} className="level" title={`Certificado de ${level} referencias`}>
                  {levelName(level)}
                </th>
              ))}
              <th>Referencias</th>
            </tr>
          </thead>
          <tbody>
            {pageItems(rows, page, size).map((row) => (
              <tr key={row.callSign} className={row.position <= 3 ? `podium podium-${row.position}` : undefined}>
                <td className="number position">{row.position}</td>
                <td>
                  <a href={href(`/participante/${row.callSign}`)}>{row.callSign}</a>
                </td>
                <td className="number">
                  <strong>{row.points}</strong>
                </td>
                {ranking.levels.map((level) => (
                  <td key={level} className="level">
                    {row.levels.includes(level) &&
                      (ranking.certificateLevels.includes(level) ? (
                        <a
                          className="medal-link"
                          href={certificateUrl(row.callSign, ranking.season, level)}
                          download={certificateFileName(row.callSign, ranking.season, levelName(level))}
                          title={`Descargar el certificado ${levelName(level)} de ${row.callSign}`}
                        >
                          <span className={levelClass(level)} role="img" aria-label={`Certificado ${levelName(level)}`} />
                        </a>
                      ) : (
                        <span className={levelClass(level)} role="img" aria-label={`Certificado ${levelName(level)}`} />
                      ))}
                  </td>
                ))}
                <td className="references">
                  {row.references.map((code) => (
                    <span key={code} className="tag">
                      {code}
                    </span>
                  ))}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <Pagination
        label="Páginas del ranking"
        total={rows.length}
        page={page}
        size={size}
        onPage={goTo}
        onSize={changeSize}
      />
      {rows.length === 0 && <p>Ningún indicativo del ranking contiene «{search.trim()}».</p>}
    </>
  )
}
