import { useState } from 'react'
import { bandName } from '../ranking.ts'
import type { SpecialRankings as Rankings, SpecialRow } from '../ranking.ts'
import { href } from '../router.ts'

/** The id of the section, for the link of the banner above the ranking. */
export const SPECIALS_ID = 'premios-especiales'

/** The lines of a card before a visitor opens the full list. */
const TOP = 10

interface Card {
  key: string
  title: string
  description: string
  /** The text of the count, such as 'fulls'. */
  unit: string
  empty: string
  rows: SpecialRow[]
}

/**
 * The special rankings of a season below the ranking (FR-PUB-16): fulls, pokers, hattricks, all QSOs, the QSOs
 * of each band and the QSOs with each operator. Each card shows the first lines and opens the full list.
 */
export function SpecialRankings({ rankings }: { rankings: Rankings }) {
  const cards: Card[] = [
    {
      key: 'full',
      title: 'Full',
      description: 'Contactó con todos los operadores de una actividad.',
      unit: 'fulls',
      empty: 'Todavía nadie hizo un full.',
      rows: rankings.full,
    },
    {
      key: 'poker',
      title: 'Poker',
      description: 'Contactó con 4 o más operadores de una misma actividad.',
      unit: 'pokers',
      empty: 'Todavía nadie hizo un poker.',
      rows: rankings.poker,
    },
    {
      key: 'hattrick',
      title: 'Hattrick',
      description: 'Contactó con 3 o más operadores de una misma actividad.',
      unit: 'hattricks',
      empty: 'Todavía nadie hizo un hattrick.',
      rows: rankings.hattrick,
    },
    {
      key: 'qsos',
      title: 'QSOs totales',
      description: 'Todos los contactos de la temporada, con todos los operadores.',
      unit: 'QSOs',
      empty: 'Todavía no hay contactos.',
      rows: rankings.qsos,
    },
    ...rankings.bands.map(({ band, rows }) => ({
      key: `band-${band}`,
      title: `QSOs en ${bandName(band)}`,
      description: `Todos los contactos de la temporada en la banda de ${bandName(band)}.`,
      unit: 'QSOs',
      empty: `Todavía no hay contactos en ${bandName(band)}.`,
      rows,
    })),
    ...rankings.operators.map(({ operator, rows }) => ({
      key: `operator-${operator}`,
      title: `QSOs con ${operator}`,
      description: `Todos los contactos de la temporada con ${operator}, en todas las bandas y actividades.`,
      unit: 'QSOs',
      empty: `Todavía no hay contactos con ${operator}.`,
      rows,
    })),
  ]

  return (
    <section className="specials" id={SPECIALS_ID} aria-labelledby={`${SPECIALS_ID}-title`}>
      <h2 id={`${SPECIALS_ID}-title`}>Premios especiales y curiosidades {rankings.season}</h2>
      <p className="hint">
        Rankings alternativos al principal: no dan puntos ni certificados. Un full, un poker y un hattrick cuentan una
        vez por actividad.
      </p>
      <div className="specials-grid">
        {cards.map((card) => (
          <SpecialCard key={card.key} card={card} />
        ))}
      </div>
    </section>
  )
}

function SpecialCard({ card }: { card: Card }) {
  const [open, setOpen] = useState(false)
  const rows = open ? card.rows : card.rows.slice(0, TOP)
  return (
    <article className="special-card">
      <h3>{card.title}</h3>
      <p className="hint">{card.description}</p>
      {card.rows.length === 0 ? (
        <p className="special-empty">{card.empty}</p>
      ) : (
        <table className="table ranking special-table">
          <thead>
            <tr>
              <th className="number">Pos.</th>
              <th>Indicativo</th>
              <th className="number">{card.unit}</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.callSign} className={row.position <= 3 ? `podium podium-${row.position}` : undefined}>
                <td className="number position">{row.position}</td>
                <td>
                  <a href={href(`/participante/${row.callSign}`)}>{row.callSign}</a>
                </td>
                <td className="number">
                  <strong>{row.count}</strong>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {card.rows.length > TOP && (
        <button type="button" className="link" onClick={() => setOpen(!open)}>
          {open ? 'Ver menos' : `Ver los ${card.rows.length}`}
        </button>
      )}
    </article>
  )
}
