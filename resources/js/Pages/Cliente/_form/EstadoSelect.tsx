import type { ComponentProps } from "react"

import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/Components/ui/select"
import { ESTADOS_DO_BRASIL, siglaDoEstado } from "./estados"

const SEM_ESTADO = "_sem" // o Radix não aceita value=""

/** Estado do cliente, sempre escolhido na lista. Mostrar a sigla não muda o que está gravado: só a escolha da pessoa muda. */
export function EstadoSelect({ valor, aoEscolher, podeFicarSem = false, disabled, ...gatilho }: {
  valor: string
  aoEscolher: (sigla: string) => void
  podeFicarSem?: boolean
} & Omit<ComponentProps<typeof SelectTrigger>, "value" | "children">) {
  const atual = siglaDoEstado(valor)
  const estranho = atual !== "" && !(atual in ESTADOS_DO_BRASIL)
  return (
    <Select value={atual} onValueChange={(v) => aoEscolher(v === SEM_ESTADO ? "" : v)} disabled={disabled ?? undefined}>
      <SelectTrigger variant="cowork" aria-label="UF" {...gatilho}>
        <SelectValue placeholder="Escolha" />
      </SelectTrigger>
      <SelectContent>
        {podeFicarSem && <SelectItem value={SEM_ESTADO}>Sem estado</SelectItem>}
        {estranho && <SelectItem value={atual}>{`"${atual}" não é um estado`}</SelectItem>}
        {Object.entries(ESTADOS_DO_BRASIL).map(([sigla, nome]) => (
          <SelectItem key={sigla} value={sigla}>{`${sigla} · ${nome}`}</SelectItem>
        ))}
      </SelectContent>
    </Select>
  )
}
