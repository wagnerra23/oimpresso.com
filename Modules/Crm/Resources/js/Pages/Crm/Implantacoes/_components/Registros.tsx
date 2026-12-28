// O que se registra numa implantação: treino, contato, reunião, risco, hora, satisfação, retenção e anotação (US-CRM-109 e US-CRM-111).

import { useState } from 'react';
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { CRM_BOTAO, CrmCartao, CrmGaveta, CrmPilula } from '../../_components/CrmBlocos';
import type { Trilhas } from '../../_components/Aulas';
import { Campo, Escolha } from '../../_components/vendas';
import { opcoesDe, useEnviar, type Opcao } from '../../_components/vendasUtil';

export interface Registro {
  id: number; tipo: string; titulo: string; texto: string | null; data: string | null; minutos: number | null; nota: number | null; dados: { participantes?: string[]; funcao?: string; decisao?: string };
  responsavel: string | null; autor: string | null; feito: boolean; atrasado: boolean;
}
export type { Trilhas } from '../../_components/Aulas';

const TIPOS: Record<string, string> = { treino: 'Treinamento', contato: 'Contato', reuniao: 'Reunião', risco: 'Risco', hora: 'Horas de trabalho', satisfacao: 'Satisfação do cliente', retencao: 'Pedido de saída', nota: 'Anotação', aceite: 'Aceite' };
const DECISOES: Record<string, string> = { ficou: 'O cliente ficou', saiu: 'O cliente saiu', pensando: 'Está pensando' };
const PRECISA_DE_DIA = ['treino', 'contato', 'reuniao', 'risco'];
const horas = (min: number) => `${Math.floor(min / 60)}h${min % 60 ? String(min % 60).padStart(2, '0') : ''}`;

export function Registros({ implantacaoId, registros, trilhas, equipe, podeEditar }: { implantacaoId: number; registros: Registro[]; trilhas: Trilhas; equipe: Opcao[]; podeEditar: boolean }) {
  const [novo, setNovo] = useState(false);
  const [fechar, setFechar] = useState<Registro | null>(null);
  const [filtro, setFiltro] = useState('');
  const vistos = registros.filter((r) => !filtro || r.tipo === filtro);
  return (
    <CrmCartao data-contract="ficha-registros" titulo="Contatos, treinos e registros"
      acao={podeEditar ? <Button size="sm" className={CRM_BOTAO} onClick={() => setNovo(true)}><Plus aria-hidden /> Registrar</Button> : undefined}>
      {registros.length > 5 && <Escolha rotulo="Mostrar" className="mb-2 h-8 w-[200px]" valor={filtro} vazio="Tudo" opcoes={opcoesDe(TIPOS).filter((o) => registros.some((r) => r.tipo === o.value))} aoMudar={setFiltro} />}
      {registros.length === 0 && <p className="m-0 py-2 text-sm text-muted-foreground">Nada registrado. Anote aqui os treinos, as conversas, os riscos e as horas.</p>}
      <ul className="m-0 list-none divide-y divide-border p-0">
        {vistos.map((r) => (
          <Inline asChild key={r.id} justify="between" align="start" gap={3} className="py-3 first:pt-0 last:pb-0"><li>
            <span className="min-w-0 flex-1 text-sm">
              <Inline gap={2} wrap><span className="font-medium">{r.titulo}</span><CrmPilula tom={r.tipo === 'risco' && !r.feito ? 'neg' : 'mute'}>{TIPOS[r.tipo] ?? r.tipo}</CrmPilula>{r.atrasado && <CrmPilula tom="warn">atrasado</CrmPilula>}{r.minutos !== null && <CrmPilula>{horas(r.minutos)}</CrmPilula>}{r.nota !== null && <CrmPilula tom={r.nota >= 9 ? 'ok' : r.nota >= 7 ? 'warn' : 'neg'}>nota {r.nota}</CrmPilula>}</Inline>
              {r.texto && <span className="mt-1 block whitespace-pre-line text-muted-foreground">{r.texto}</span>}
              {(r.dados.participantes?.length ?? 0) > 0 && <span className="block text-xs text-muted-foreground">Participaram: {r.dados.participantes!.join(', ')}</span>}
              {r.dados.decisao && <span className="block text-xs text-muted-foreground">{DECISOES[r.dados.decisao] ?? r.dados.decisao}</span>}
              <span className="block text-xs text-muted-foreground">{[r.data, r.responsavel ?? r.autor].filter(Boolean).join(' · ')}</span>
            </span>
            {podeEditar && !r.feito && <Button variant="outline" size="sm" className={CRM_BOTAO} aria-label={`Marcar como feito: ${r.titulo}`} onClick={() => setFechar(r)}>{r.tipo === 'risco' ? 'Resolvido' : 'Feito'}</Button>}
          </li></Inline>
        ))}
      </ul>
      {novo && <NovoRegistro implantacaoId={implantacaoId} trilhas={trilhas} equipe={equipe} onFechar={() => setNovo(false)} />}
      {fechar && <FecharRegistro implantacaoId={implantacaoId} r={fechar} onFechar={() => setFechar(null)} />}
    </CrmCartao>
  );
}

const nomes = (t: string) => t.split(/[\n,;]/).map((x) => x.trim()).filter(Boolean);

function NovoRegistro({ implantacaoId, trilhas, equipe, onFechar }: { implantacaoId: number; trilhas: Trilhas; equipe: Opcao[]; onFechar: () => void }) {
  const { ocupado, erros, enviar } = useEnviar();
  const [f, setF] = useState({ tipo: 'contato', titulo: '', texto: '', data: '', horas: 0, minutos: 0, nota: '', responsavel_id: '', funcao: '', decisao: '' });
  const comDia = PRECISA_DE_DIA.includes(f.tipo);
  const aulas = trilhas.find((t) => t.funcao === f.funcao)?.aulas ?? [];
  const minutos = f.horas * 60 + f.minutos;
  const falta = !f.titulo.trim() ? 'Diga o que é.' : f.tipo === 'hora' && minutos < 1 ? 'Informe o tempo.' : f.tipo === 'satisfacao' && f.nota === '' ? 'Dê a nota de 0 a 10.' : f.tipo === 'risco' && (!f.data || !f.responsavel_id) ? 'Risco precisa de dono e de data.' : null;
  const salvar = () => enviar('post', `/crm/implantacoes/${implantacaoId}/registros`, {
    tipo: f.tipo, titulo: f.titulo, texto: f.texto.trim() || null, data: f.data || null, minutos: f.tipo === 'hora' ? minutos : null, nota: f.tipo === 'satisfacao' ? Number(f.nota) : null, responsavel_id: f.responsavel_id ? Number(f.responsavel_id) : null,
    dados: { ...(f.tipo === 'treino' && f.funcao ? { funcao: f.funcao } : {}), ...(f.tipo === 'retencao' && f.decisao ? { decisao: f.decisao } : {}) },
  }, onFechar);
  return (
    <CrmGaveta titulo="Registrar" onFechar={onFechar} rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || falta !== null} aria-describedby={falta ? 'rg-falta' : undefined} onClick={salvar}>{ocupado ? 'Salvando…' : 'Registrar'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        <Campo id="rg-tipo" rotulo="O quê"><Escolha id="rg-tipo" valor={f.tipo} opcoes={opcoesDe(TIPOS).filter((o) => o.value !== 'aceite')} aoMudar={(v) => setF({ ...f, tipo: v })} /></Campo>
        {f.tipo === 'treino' && trilhas.length > 0 && <Campo id="rg-funcao" rotulo="Trilha da função"><Escolha id="rg-funcao" valor={f.funcao} vazio="Sem trilha" opcoes={trilhas.map((t) => ({ value: t.funcao, label: t.funcao }))} aoMudar={(v) => setF({ ...f, funcao: v, titulo: f.titulo || (v ? `Treino: ${v}` : '') })} /></Campo>}
        {f.tipo === 'treino' && aulas.length > 0 && <ul className="m-0 list-disc rounded-md bg-muted p-3 pl-7 text-sm">{aulas.map((a) => <li key={a.titulo}>{a.ajuda ? <a className="text-primary underline-offset-4 hover:underline" href={a.ajuda} target="_blank" rel="noreferrer">{a.titulo}</a> : a.titulo}</li>)}</ul>}
        <Campo id="rg-titulo" rotulo="Título" erro={erros.titulo}><Input id="rg-titulo" maxLength={191} value={f.titulo} onChange={(e) => setF({ ...f, titulo: e.target.value })} /></Campo>
        {f.tipo === 'hora' && <Grid cols={2} gap={3}><Campo id="rg-h" rotulo="Horas"><Input id="rg-h" type="number" min={0} max={24} value={f.horas} onChange={(e) => setF({ ...f, horas: Number(e.target.value) })} /></Campo><Campo id="rg-m" rotulo="Minutos"><Input id="rg-m" type="number" min={0} max={59} value={f.minutos} onChange={(e) => setF({ ...f, minutos: Number(e.target.value) })} /></Campo></Grid>}
        {f.tipo === 'satisfacao' && <Campo id="rg-nota" rotulo="Nota de 0 a 10" erro={erros.nota} ajuda="Quanto o cliente indicaria o sistema para um conhecido."><Input id="rg-nota" type="number" min={0} max={10} value={f.nota} onChange={(e) => setF({ ...f, nota: e.target.value })} /></Campo>}
        {f.tipo === 'retencao' && <Campo id="rg-decisao" rotulo="Como terminou"><Escolha id="rg-decisao" valor={f.decisao} vazio="Ainda não terminou" opcoes={opcoesDe(DECISOES)} aoMudar={(v) => setF({ ...f, decisao: v })} /></Campo>}
        <Grid cols={2} gap={3}>
          <Campo id="rg-data" rotulo={comDia ? 'Para quando' : 'Dia'} erro={erros.data}><Input id="rg-data" type="date" max={f.tipo === 'hora' ? new Date().toLocaleDateString('en-CA') : undefined} value={f.data} onChange={(e) => setF({ ...f, data: e.target.value })} /></Campo>
          <Campo id="rg-quem" rotulo={f.tipo === 'risco' ? 'Responsável' : 'Responsável (opcional)'}><Escolha id="rg-quem" valor={f.responsavel_id} vazio="Ninguém" opcoes={equipe} aoMudar={(v) => setF({ ...f, responsavel_id: v })} /></Campo>
        </Grid>
        <Campo id="rg-texto" rotulo={f.tipo === 'retencao' ? 'Motivo e o que foi oferecido' : 'Detalhes (opcional)'}><Textarea id="rg-texto" rows={4} maxLength={5000} value={f.texto} onChange={(e) => setF({ ...f, texto: e.target.value })} /></Campo>
        {falta && <p id="rg-falta" className="m-0 text-xs text-muted-foreground">{falta}</p>}
      </Stack>
    </CrmGaveta>
  );
}

function FecharRegistro({ implantacaoId, r, onFechar }: { implantacaoId: number; r: Registro; onFechar: () => void }) {
  const { ocupado, enviar } = useEnviar();
  const [texto, setTexto] = useState('');
  const [quem, setQuem] = useState((r.dados.participantes ?? []).join(', '));
  const treino = r.tipo === 'treino';
  return (
    <CrmGaveta titulo={r.tipo === 'risco' ? 'Risco resolvido' : 'Marcar como feito'} subtitulo={r.titulo} onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || (treino && nomes(quem).length === 0)} onClick={() => enviar('post', `/crm/implantacoes/${implantacaoId}/registros/${r.id}`, { feito: true, texto: texto.trim() || null, dados: treino ? { participantes: nomes(quem) } : {} }, onFechar)}>{ocupado ? 'Salvando…' : 'Salvar'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        {treino && <Campo id="fr-quem" rotulo="Quem participou" ajuda="Separe os nomes por vírgula."><Textarea id="fr-quem" rows={2} value={quem} onChange={(e) => setQuem(e.target.value)} /></Campo>}
        <Campo id="fr-texto" rotulo="Como foi"><Textarea id="fr-texto" rows={4} maxLength={5000} value={texto} onChange={(e) => setTexto(e.target.value)} /></Campo>
      </Stack>
    </CrmGaveta>
  );
}
