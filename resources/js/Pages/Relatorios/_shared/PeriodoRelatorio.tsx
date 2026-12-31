// Barra de período dos relatórios no desenho do `PeriodBar` do Design System: atalhos
// Dia / Semana / Mês num grupo segmentado + os campos De / Até, cada um com o rótulo do DS em cima.
// Os campos de data são o `Input` do sistema (30 px · 12,5 px), na altura compacta decidida pelo
// Wagner (2026-05-27, mantida nos relatórios em 2026-12-03). O DS já prevê o campo de data nativo
// quando não há DatePicker, que é o caso da produção.
import { useEffect, useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { ATALHOS, ajustarIntervalo, atalhoAtivo, dataCompleta, janelaDoAtalho } from './periodo';

const rotuloDS = 'text-[10.5px] font-semibold uppercase leading-none tracking-[.06em] text-[var(--text-mute)]';

const largura = 'w-[152px] max-sm:w-[calc(50%-6px)]';
/** Data vazia não vai para o papel. */
const campoDaData = (data: string) => (data ? largura : `${largura} print:hidden`);
/** No papel sai escrita, dia/mês/ano: o campo do navegador traz o ícone e a ordem do computador de quem imprime. */
const noPapel = (iso: string) => iso.split('-').reverse().join('/');

export function PeriodoRelatorio({
  inicio,
  fim,
  onChange,
  aceitaVazio = false,
  rotulo = 'Período',
  semAtalhos = false,
}: {
  inicio: string;
  fim: string;
  onChange: (inicio: string, fim: string) => void;
  /** false (padrão): apagar uma data não dispara nada, como as telas já faziam. */
  aceitaVazio?: boolean;
  /** Tela com dois períodos: o nome entra nos rótulos ("Compra de", "Compra até"). */
  rotulo?: string;
  semAtalhos?: boolean;
}) {
  const nome = rotulo === 'Período' ? null : rotulo;
  const ativo = atalhoAtivo(inicio, fim);
  // Rascunho do que está no campo: enquanto o ano é digitado o campo mostra o parcial, mas só a data
  // completa consulta. Volta a seguir as props quando o filtro aplicado muda.
  const [rascunho, setRascunho] = useState({ inicio, fim });
  useEffect(() => setRascunho({ inicio, fim }), [inicio, fim]);

  const mudar = (lado: 'inicio' | 'fim', valor: string) => {
    if (!valor && !aceitaVazio) return;
    setRascunho((r) => ({ ...r, [lado]: valor }));
    // Ano ainda sendo digitado (0002, 0020, 0202…): espera a data completa para consultar.
    if (valor && !dataCompleta(valor)) return;
    const r = ajustarIntervalo(lado === 'inicio' ? valor : inicio, lado === 'fim' ? valor : fim, lado);
    onChange(r.inicio, r.fim);
  };

  return (
    <Inline wrap align="end" gap={3} className="max-sm:w-full">
      {semAtalhos ? null : <Stack gap={1} className="max-sm:w-full print:hidden">
        <span className={rotuloDS}>{rotulo}</span>
        <div
          role="group"
          aria-label={rotulo}
          className="inline-flex h-[30px] max-sm:w-full max-sm:*:flex-1 items-center gap-0.5 rounded-[9px] border border-[var(--border)] bg-[var(--bg-2)] p-[3px] shadow-[inset_0_1px_2px_rgba(0,0,0,.05)]"
        >
          {ATALHOS.map((a) => {
            const on = ativo === a.id;
            return (
              <button
                key={a.id}
                type="button"
                aria-pressed={on}
                onClick={() => {
                  const j = janelaDoAtalho(a.id);
                  onChange(j.inicio, j.fim);
                }}
                className={
                  on
                    ? 'h-full rounded-[7px] bg-[var(--surface)] px-3 text-[12.5px] font-semibold leading-none text-[var(--text)] shadow-[0_1px_2px_rgba(0,0,0,.16)]'
                    : 'h-full rounded-[7px] bg-transparent px-3 text-[12.5px] font-medium leading-none text-[var(--text-dim)] transition-colors hover:text-[var(--text)]'
                }
              >
                {a.rotulo}
              </button>
            );
          })}
        </div>
      </Stack>}
      <Stack gap={1} className={campoDaData(inicio)}>
        <span className={rotuloDS}>{nome ? `${nome} de` : 'De'}</span>
        <span className="hidden text-[12.5px] print:block">{noPapel(inicio)}</span>
        <Input type="date" className="print:hidden" aria-label={nome ? `${nome}, início` : 'Início'} value={rascunho.inicio} onChange={(e) => mudar('inicio', e.target.value)} />
      </Stack>
      <Stack gap={1} className={campoDaData(fim)}>
        <span className={rotuloDS}>{nome ? `${nome} até` : 'Até'}</span>
        <span className="hidden text-[12.5px] print:block">{noPapel(fim)}</span>
        <Input type="date" className="print:hidden" aria-label={nome ? `${nome}, fim` : 'Fim'} value={rascunho.fim} onChange={(e) => mudar('fim', e.target.value)} />
      </Stack>
    </Inline>
  );
}
