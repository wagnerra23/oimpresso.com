// Quem recebe contato novo, prazo do primeiro retorno, equipes, metas e comissão (US-CRM-102 e US-CRM-103).

import { useState } from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Grid, Inline, Stack } from '@/Components/layout';
import { CRM_BOTAO, CrmCartao } from '../../_components/CrmBlocos';
import { Campo, Escolha } from '../../_components/vendas';
import { opcoesDe, useEnviar, type Opcao } from '../../_components/vendasUtil';
import { PORTES } from '../../Negocio/_components/tipos';
import type { Ajustes } from './tipos';

export function Salvar({ chave, valor, desligado }: { chave: string; valor: unknown; desligado?: boolean }) {
  const { ocupado, enviar } = useEnviar();
  return <Button size="sm" className="self-start" disabled={ocupado || desligado} onClick={() => enviar('put', `/crm/vendas/ajustes/valor/${chave}`, { valor })}>{ocupado ? 'Salvando…' : 'Salvar'}</Button>;
}

export function Marcar({ rotulo, opcoes, valor, aoMudar }: { rotulo: string; opcoes: Opcao[]; valor: string[]; aoMudar: (v: string[]) => void }) {
  return (
    <fieldset className="m-0 border-0 p-0">
      <legend className="mb-1 p-0 text-[12.5px] font-medium">{rotulo}</legend>
      <Inline gap={3} wrap>
        {opcoes.map((o) => <Label key={o.value} className="flex min-h-7 cursor-pointer items-center gap-1.5 text-sm font-normal"><Checkbox checked={valor.includes(o.value)} onCheckedChange={(v) => aoMudar(v === true ? [...valor, o.value] : valor.filter((x) => x !== o.value))} />{o.label}</Label>)}
      </Inline>
    </fieldset>
  );
}

const DIAS: Opcao[] = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'].map((label, i) => ({ value: String(i + 1), label }));

export function ContatosNovos({ ajustes, equipe, ramos }: { ajustes: Ajustes; equipe: Opcao[]; ramos: Record<string, string> }) {
  const [quem, setQuem] = useState(ajustes.rodizio.quem);
  const [r, setR] = useState(ajustes.retorno);
  const muda = (i: number, x: Partial<(typeof quem)[number]>) => setQuem(quem.map((q, j) => (j === i ? { ...q, ...x } : q)));
  const listaRamos = opcoesDe(ramos).filter((x) => x.value !== 'geral');
  return (
    <Stack gap={4}>
      <CrmCartao data-contract="ajustes-rodizio" titulo="Quem recebe contato novo">
        <Stack gap={3}>
          <p className="m-0 text-sm text-muted-foreground">Os contatos vão um para cada pessoa, na ordem. Quem não marca ramo, porte nem região recebe de tudo.</p>
          {quem.map((q, i) => (
            <Stack key={i} gap={3} className="rounded-lg border p-3">
              <Inline gap={2} align="end"><div className="max-w-xs flex-1"><Campo id={`rz-${i}`} rotulo={`${i + 1}º da vez`}><Escolha id={`rz-${i}`} valor={String(q.user_id || '')} opcoes={equipe} aoMudar={(v) => muda(i, { user_id: Number(v) })} /></Campo></div>
                <Button variant="ghost" size="icon" aria-label="Tirar da vez" onClick={() => setQuem(quem.filter((_, j) => j !== i))}><Trash2 aria-hidden /></Button></Inline>
              <Marcar rotulo="Só estes ramos" opcoes={listaRamos} valor={q.ramos} aoMudar={(v) => muda(i, { ramos: v })} />
              <Marcar rotulo="Só estes portes" opcoes={opcoesDe(PORTES)} valor={q.portes} aoMudar={(v) => muda(i, { portes: v })} />
              <Campo id={`rz-reg-${i}`} rotulo="Só estas regiões" ajuda="Estado ou cidade, separados por vírgula. Ex.: SC, Porto Alegre"><Input id={`rz-reg-${i}`} defaultValue={q.regioes.join(', ')} onBlur={(e) => muda(i, { regioes: e.target.value.split(',').map((x) => x.trim()).filter(Boolean) })} /></Campo>
            </Stack>
          ))}
          <Inline gap={2}><Button variant="outline" size="sm" className={CRM_BOTAO} onClick={() => setQuem([...quem, { user_id: 0, ramos: [], regioes: [], portes: [] }])}><Plus aria-hidden /> Pessoa</Button></Inline>
          <Salvar chave="rodizio" valor={{ quem }} desligado={quem.some((q) => !q.user_id)} />
        </Stack>
      </CrmCartao>
      <CrmCartao data-contract="ajustes-retorno" titulo="Prazo do primeiro retorno">
        <Stack gap={3}>
          <Grid fit="xs" gap={3} className="max-w-xl">
            <Campo id="rt-h" rotulo="Em até (horas)"><NumericInputPtBR id="rt-h" value={r.horas} onChange={(v) => setR({ ...r, horas: v })} /></Campo>
            <Campo id="rt-abre" rotulo="Atende das"><Input id="rt-abre" type="time" value={r.abre} onChange={(e) => setR({ ...r, abre: e.target.value })} /></Campo>
            <Campo id="rt-fecha" rotulo="até as"><Input id="rt-fecha" type="time" value={r.fecha} onChange={(e) => setR({ ...r, fecha: e.target.value })} /></Campo>
          </Grid>
          <Marcar rotulo="Dias de atendimento" opcoes={DIAS} valor={r.dias.map(String)} aoMudar={(v) => setR({ ...r, dias: v.map(Number).sort() })} />
          <p className="m-0 text-xs text-muted-foreground">O prazo só conta dentro do horário. Contato que chega sexta à noite vence na segunda de manhã.</p>
          <Salvar chave="retorno" valor={r} />
        </Stack>
      </CrmCartao>
    </Stack>
  );
}

export function EquipesDeVenda({ ajustes, equipe }: { ajustes: Ajustes; equipe: Opcao[] }) {
  const [l, setL] = useState(ajustes.equipes.equipes);
  const muda = (i: number, x: Partial<(typeof l)[number]>) => setL(l.map((e, j) => (j === i ? { ...e, ...x } : e)));
  return (
    <CrmCartao data-contract="ajustes-equipes" titulo="Equipes">
      <Stack gap={3}>
        <p className="m-0 text-sm text-muted-foreground">Com “Cada vendedor vê os seus” ligado, o gerente vê os negócios da equipe dele.</p>
        {l.map((e, i) => (
          <Stack key={i} gap={3} className="rounded-lg border p-3">
            <div className="grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]">
              <Campo id={`eq-n-${i}`} rotulo="Nome"><Input id={`eq-n-${i}`} maxLength={80} value={e.nome} onChange={(x) => muda(i, { nome: x.target.value })} /></Campo>
              <Campo id={`eq-g-${i}`} rotulo="Gerente"><Escolha id={`eq-g-${i}`} valor={String(e.gerente_id || '')} opcoes={equipe} aoMudar={(v) => muda(i, { gerente_id: Number(v) })} /></Campo>
              <Button variant="ghost" size="icon" aria-label="Tirar equipe" onClick={() => setL(l.filter((_, j) => j !== i))}><Trash2 aria-hidden /></Button>
            </div>
            <Marcar rotulo="Vendedores" opcoes={equipe} valor={e.membros.map(String)} aoMudar={(v) => muda(i, { membros: v.map(Number) })} />
          </Stack>
        ))}
        <Button variant="outline" size="sm" className={`${CRM_BOTAO} self-start`} onClick={() => setL([...l, { nome: '', gerente_id: 0, membros: [] }])}><Plus aria-hidden /> Equipe</Button>
        <Salvar chave="equipes" valor={{ equipes: l }} desligado={l.some((e) => !e.nome.trim() || !e.gerente_id)} />
      </Stack>
    </CrmCartao>
  );
}

export function MetasEComissao({ ajustes, equipe, mesAtual }: { ajustes: Ajustes; equipe: Opcao[]; mesAtual: string }) {
  const [mes, setMes] = useState(mesAtual);
  const [meses, setMeses] = useState<Record<string, Record<string, number>>>(Array.isArray(ajustes.metas.meses) ? {} : ajustes.metas.meses);
  const [pct, setPct] = useState(ajustes.comissao.pct);
  return (
    <Stack gap={4}>
      <CrmCartao data-contract="ajustes-metas" titulo="Meta do mês">
        <Stack gap={3}>
          <div className="w-44"><Campo id="mt-mes" rotulo="Mês"><Input id="mt-mes" type="month" value={mes} onChange={(e) => e.target.value && setMes(e.target.value)} /></Campo></div>
          <Grid min="sm" gap={3}>{equipe.map((p) => <Campo key={p.value} id={`mt-${p.value}`} rotulo={p.label}><NumericInputPtBR id={`mt-${p.value}`} value={meses[mes]?.[p.value] ?? 0} onChange={(v) => setMeses((m) => ({ ...m, [mes]: { ...(m[mes] ?? {}), [p.value]: v } }))} /></Campo>)}</Grid>
          <Salvar chave="metas" valor={{ meses }} />
        </Stack>
      </CrmCartao>
      <CrmCartao data-contract="ajustes-comissao" titulo="Comissão">
        <Stack gap={3}><div className="w-44"><Campo id="cm-pct" rotulo="Percentual sobre o vendido" ajuda="Só mostra a conta. Não paga nem lança."><NumericInputPtBR id="cm-pct" value={pct} onChange={setPct} /></Campo></div><Salvar chave="comissao" valor={{ pct }} /></Stack>
      </CrmCartao>
    </Stack>
  );
}
