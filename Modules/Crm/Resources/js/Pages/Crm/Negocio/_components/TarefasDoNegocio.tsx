import { useState } from 'react';
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { CRM_BOTAO, CrmCartao, CrmGaveta, CrmPilula } from '../../_components/CrmBlocos';
import { Campo, Escolha } from '../../_components/vendas';
import { dataHora, opcoesDe, useEnviar, type Opcao } from '../../_components/vendasUtil';
import type { Tarefa } from './tipos';

/** O que falta fazer vem em cima, do mais atrasado ao mais longe; o que já foi feito fica recolhido. */
export function TarefasDoNegocio({ negocioId, tarefas, tipos, equipe, responsavelId, podeEditar }: {
  negocioId: number; tarefas: Tarefa[]; tipos: Record<string, string>; equipe: Opcao[]; responsavelId: string; podeEditar: boolean;
}) {
  const [nova, setNova] = useState(false);
  const [feita, setFeita] = useState<Tarefa | null>(null);
  const [remarcar, setRemarcar] = useState<Tarefa | null>(null);
  const [verFeitas, setVerFeitas] = useState(false);
  const abertas = tarefas.filter((t) => !t.feita_em);
  const prontas = tarefas.filter((t) => t.feita_em);
  return (
    <CrmCartao data-contract="negocio-tarefas" titulo="Tarefas" nota={abertas.length ? `${abertas.length} para fazer` : undefined}
      acao={podeEditar ? <Button size="sm" className={CRM_BOTAO} onClick={() => setNova(true)}><Plus aria-hidden /> Marcar tarefa</Button> : undefined}>
      {abertas.length === 0 && <p className="m-0 py-2 text-sm text-muted-foreground">Nenhuma tarefa marcada. Marque o próximo passo para este negócio não esfriar.</p>}
      <ul className="m-0 list-none divide-y divide-border p-0">
        {abertas.map((t) => (
          <Inline asChild key={t.id} justify="between" gap={3} wrap className="py-2.5 first:pt-0 last:pb-0">
            <li>
              <span className="min-w-0 flex-1">
                <span className="block text-sm font-medium">{t.titulo}</span>
                <Inline gap={2} wrap className="mt-1 text-xs text-muted-foreground">
                  <CrmPilula tom={t.atrasada ? 'neg' : 'mute'}>{t.atrasada ? 'atrasada · ' : ''}{dataHora(t.vence_em)}</CrmPilula>
                  <span>{t.tipo}{t.responsavel ? ` · ${t.responsavel}` : ''}</span>
                  {t.link && <a className="text-primary underline-offset-4 hover:underline" href={t.link} target="_blank" rel="noreferrer">Abrir a sala</a>}
                </Inline>
              </span>
              {podeEditar && (
                <Inline gap={1}>
                  <Button variant="ghost" size="sm" className={CRM_BOTAO} onClick={() => setRemarcar(t)}>Remarcar</Button>
                  <Button variant="outline" size="sm" className={CRM_BOTAO} onClick={() => setFeita(t)}>Feita</Button>
                </Inline>
              )}
            </li>
          </Inline>
        ))}
      </ul>
      {prontas.length > 0 && (
        <>
          <Button variant="ghost" size="sm" className={`${CRM_BOTAO} mt-2`} aria-expanded={verFeitas} onClick={() => setVerFeitas((v) => !v)}>{verFeitas ? 'Esconder feitas' : `Ver ${prontas.length} feita${prontas.length > 1 ? 's' : ''}`}</Button>
          {verFeitas && (
            <ul className="m-0 mt-1 list-none divide-y divide-border p-0 text-sm text-muted-foreground">
              {prontas.map((t) => <li key={t.id} className="py-2">{t.titulo}{t.resultado ? `: ${t.resultado}` : ''} <span className="text-xs">({t.feita_em})</span></li>)}
            </ul>
          )}
        </>
      )}
      {nova && <NovaTarefa negocioId={negocioId} tipos={tipos} equipe={equipe} responsavelId={responsavelId} onFechar={() => setNova(false)} />}
      {feita && <Concluir negocioId={negocioId} tarefa={feita} onFechar={() => setFeita(null)} />}
      {remarcar && <Remarcar negocioId={negocioId} tarefa={remarcar} onFechar={() => setRemarcar(null)} />}
    </CrmCartao>
  );
}

function NovaTarefa({ negocioId, tipos, equipe, responsavelId, onFechar }: { negocioId: number; tipos: Record<string, string>; equipe: Opcao[]; responsavelId: string; onFechar: () => void }) {
  const { ocupado, erros, enviar } = useEnviar();
  const [f, setF] = useState({ tipo: 'retorno', titulo: '', vence_em: '', responsavel_id: responsavelId, link: '' });
  const comSala = f.tipo === 'demonstracao' || f.tipo === 'reuniao';
  const falta = !f.titulo.trim() || !f.vence_em;
  return (
    <CrmGaveta titulo="Marcar tarefa" subtitulo="O próximo passo, com dia e responsável." onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || falta} onClick={() => enviar('post', `/crm/negocios/${negocioId}/tarefas`, { ...f, link: comSala && f.link.trim() ? f.link.trim() : null, responsavel_id: Number(f.responsavel_id) }, onFechar)}>{ocupado ? 'Salvando…' : 'Marcar'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        <Campo id="t-titulo" rotulo="O que fazer" erro={erros.titulo}><Input id="t-titulo" value={f.titulo} maxLength={191} placeholder="Ex.: ligar para tirar dúvida do prazo" onChange={(e) => setF({ ...f, titulo: e.target.value })} /></Campo>
        <Grid cols={2} gap={3}>
          <Campo id="t-tipo" rotulo="Tipo"><Escolha id="t-tipo" valor={f.tipo} opcoes={opcoesDe(tipos).filter((o) => o.value !== 'aviso')} aoMudar={(v) => setF({ ...f, tipo: v })} /></Campo>
          <Campo id="t-quando" rotulo="Quando" erro={erros.vence_em}><Input id="t-quando" type="datetime-local" value={f.vence_em} onChange={(e) => setF({ ...f, vence_em: e.target.value })} /></Campo>
        </Grid>
        {comSala && <Campo id="t-link" rotulo="Link da sala (opcional)" erro={erros.link}><Input id="t-link" inputMode="url" maxLength={500} placeholder="https://" value={f.link} onChange={(e) => setF({ ...f, link: e.target.value })} /></Campo>}
        <Campo id="t-quem" rotulo="Responsável"><Escolha id="t-quem" valor={f.responsavel_id} opcoes={equipe} aoMudar={(v) => setF({ ...f, responsavel_id: v })} /></Campo>
      </Stack>
    </CrmGaveta>
  );
}

function Concluir({ negocioId, tarefa, onFechar }: { negocioId: number; tarefa: Tarefa; onFechar: () => void }) {
  const { ocupado, enviar } = useEnviar();
  const [resultado, setResultado] = useState('');
  const [viu, setViu] = useState('');
  const [faltou, setFaltou] = useState('');
  const [proxima, setProxima] = useState({ titulo: '', vence_em: '' });
  const texto = tarefa.demonstracao ? [viu.trim() && `Viu: ${viu.trim()}`, faltou.trim() && `Faltou: ${faltou.trim()}`].filter(Boolean).join('. ') : resultado.trim();
  const meio = !!proxima.titulo.trim() !== !!proxima.vence_em;
  return (
    <CrmGaveta titulo="Tarefa feita" subtitulo={tarefa.titulo} onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || meio} onClick={() => enviar('patch', `/crm/negocios/${negocioId}/tarefas/${tarefa.id}`, { feita: true, resultado: texto || null, ...(proxima.titulo.trim() ? { proxima } : {}) }, onFechar)}>{ocupado ? 'Salvando…' : 'Marcar como feita'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        {tarefa.demonstracao ? (
          <>
            <Campo id="t-viu" rotulo="O que o cliente viu"><Textarea id="t-viu" rows={2} maxLength={450} value={viu} onChange={(e) => setViu(e.target.value)} /></Campo>
            <Campo id="t-faltou" rotulo="O que faltou ou ele pediu" ajuda="Fica na história do negócio."><Textarea id="t-faltou" rows={2} maxLength={450} value={faltou} onChange={(e) => setFaltou(e.target.value)} /></Campo>
          </>
        ) : <Campo id="t-resultado" rotulo="Como foi? (opcional)" ajuda="Fica na história do negócio."><Input id="t-resultado" value={resultado} maxLength={1000} onChange={(e) => setResultado(e.target.value)} /></Campo>}
        <Campo id="t-prox" rotulo="Próximo passo (opcional)"><Input id="t-prox" maxLength={191} value={proxima.titulo} onChange={(e) => setProxima({ ...proxima, titulo: e.target.value })} /></Campo>
        <Campo id="t-prox-em" rotulo="Quando" ajuda={meio ? 'O próximo passo precisa do texto e da data.' : undefined}><Input id="t-prox-em" type="datetime-local" value={proxima.vence_em} onChange={(e) => setProxima({ ...proxima, vence_em: e.target.value })} /></Campo>
      </Stack>
    </CrmGaveta>
  );
}

function Remarcar({ negocioId, tarefa, onFechar }: { negocioId: number; tarefa: Tarefa; onFechar: () => void }) {
  const { ocupado, erros, enviar } = useEnviar();
  const [quando, setQuando] = useState(tarefa.vence_em.slice(0, 16));
  return (
    <CrmGaveta titulo="Remarcar tarefa" subtitulo={tarefa.titulo} onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || !quando} onClick={() => enviar('patch', `/crm/negocios/${negocioId}/tarefas/${tarefa.id}`, { vence_em: quando }, onFechar)}>{ocupado ? 'Salvando…' : 'Remarcar'}</Button></>}>
      <div className="px-[18px] pb-4"><Campo id="t-novo" rotulo="Nova data" erro={erros.vence_em}><Input id="t-novo" type="datetime-local" value={quando} onChange={(e) => setQuando(e.target.value)} /></Campo></div>
    </CrmGaveta>
  );
}
