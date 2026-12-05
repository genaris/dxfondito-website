import { useState } from 'react'
import type { ProgramReferences } from '../activities.ts'
import { adifTargets, adifUrl, normalizeSuffix } from '../live.ts'

/**
 * The links to the ADIF file of each operator (FR-LIVE-13). In an EFE activity the stations have no suffix: the user
 * writes one for an activity away from home. The suffix goes only in the file.
 * The user selects the program of the file, if the activity has references in POTA, LLOTA or PPER (FR-LIVE-16).
 */
export function AdifLinks({
  activityId,
  series,
  programReferences,
  operators,
}: {
  activityId: number
  series: string
  programReferences: ProgramReferences | undefined
  operators: { id: number; label: string }[]
}) {
  const [suffix, setSuffix] = useState('')
  const [selected, setSelected] = useState('')
  const targets = adifTargets(programReferences)
  const target = targets.find((item) => `${item.program} ${item.reference}` === selected) ?? null
  return (
    <>
      {series === 'EFE' && (
        <div className="form">
          <label>
            Sufijo, si se operó fuera del QTH
            <input value={suffix} placeholder="D" onChange={(event) => setSuffix(normalizeSuffix(event.target.value))} />
          </label>
          <p className="hint">Se agrega a la distintiva sólo en el ADIF que se baja. Por ejemplo, con D queda LU2AOG/D.</p>
        </div>
      )}
      <p className="actions">
        {targets.length === 0 ? (
          <span>ADIF para QRZ y LdA:</span>
        ) : (
          <label className="inline-field">
            ADIF para{' '}
            <select value={selected} onChange={(event) => setSelected(event.target.value)}>
              <option value="">QRZ y LdA</option>
              {targets.map(({ program, reference }) => (
                <option key={`${program} ${reference}`} value={`${program} ${reference}`}>
                  {program} · {reference}
                </option>
              ))}
            </select>
          </label>
        )}
        {operators.map((operator) => (
          <a key={operator.id} className="chip" href={adifUrl(activityId, operator.id, suffix, target)}>
            {suffix ? `${operator.label}/${suffix}` : operator.label}
          </a>
        ))}
      </p>
    </>
  )
}
