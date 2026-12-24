import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Grid, Inline, Stack } from '@/Components/layout';
import CustomerSearchAutocomplete from '@/Pages/Sells/_components/CustomerSearchAutocomplete';
import { CRM_BOTAO, CrmCartao, CrmGaveta, CrmMini } from '../../_components/CrmBlocos';
import { Campo, Escolha } from '../../_components/vendas';
import { brl, dataHora, opcoesDe, useEnviar, type Opcao } from '../../_components/vendasUtil';
import { PAPEIS, PORTES, URGENCIAS, type NegocioCompleto, type Pessoa } from './tipos';

export type PerguntasDoRamo = Array<{ ramo: string; perguntas: Array<{ chave: string; texto: string }> }>;

export function DadosDoNegocio({ n, equipe, podeEditar }: { n: NegocioCompleto; equipe: Opcao[]; podeEditar: boolean }) {
  const [aberto, setAberto] = useState(false);
  const dono = equipe.find((e) => e.value === n.responsavel_id)?.label ?? 'Fora da equipe';
  return (
    <CrmCartao data-contract="negocio-dados" titulo="Dados" acao={podeEditar ? <Button variant="outline" size="sm" className={CRM_BOTAO} onClick={() => setAberto(true)}>Editar</Button> : undefined}>
      <CrmMini linhas={[
        ['Valor', `${brl(n.valor)}${n.valor_confirmado ? ' · confirmado' : ''}`],
        ['Previsão', n.fechamento_previsto ? dataHora(n.fechamento_previsto).slice(0, 10) : 'Sem data'],
        ['Responsável', dono],
        ['Telefone', n.contato?.telefone ?? 'Sem telefone'],
        ['E-mail', n.contato?.email ?? 'Sem e-mail'],
        ...(n.indicado_por ? [['Indicado por', n.indicado_por]] : []),
      ]} />
      {n.contato && <Link href={`/contacts/${n.contato.id}`} className="mt-3 inline-block text-sm text-primary underline-offset-4 hover:underline">Abrir o cadastro do cliente</Link>}
      {aberto && <EditarDados n={n} equipe={equipe} onFechar={() => setAberto(false)} />}
    </CrmCartao>
  );
}

function EditarDados({ n, equipe, onFechar }: { n: NegocioCompleto; equipe: Opcao[]; onFechar: () => void }) {
  const { ocupado, erros, enviar } = useEnviar();
  const [f, setF] = useState({ titulo: n.titulo, valor_estimado: n.valor, valor_confirmado: n.valor_confirmado, data_fechamento_prevista: n.fechamento_previsto?.slice(0, 10) ?? '', owner_user_id: n.responsavel_id, contact_id: n.contato?.id ?? null, indicado_por_id: n.indicado_por_id });
  const salvar = () => enviar('patch', `/crm/negocios/${n.id}`, { ...f, versao: n.versao, valor_estimado: Math.round(f.valor_estimado * 100) / 100, data_fechamento_prevista: f.data_fechamento_prevista || null, owner_user_id: Number(f.owner_user_id) }, onFechar);
  return (
    <CrmGaveta titulo="Dados do negócio" onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || !f.titulo.trim()} onClick={salvar}>{ocupado ? 'Salvando…' : 'Salvar'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        <Campo id="d-titulo" rotulo="Título" erro={erros.titulo}><Input id="d-titulo" maxLength={191} value={f.titulo} onChange={(e) => setF({ ...f, titulo: e.target.value })} /></Campo>
        <Campo id="d-cliente" rotulo="Cliente" erro={erros.contact_id}><CustomerSearchAutocomplete defaultName={n.contato?.nome ?? ''} onSelect={(c) => setF((a) => ({ ...a, contact_id: c.id }))} onClear={() => setF((a) => ({ ...a, contact_id: null }))} /></Campo>
        <Grid cols={2} gap={3}>
          <Campo id="d-valor" rotulo="Valor (R$)" erro={erros.valor_estimado}><NumericInputPtBR id="d-valor" value={f.valor_estimado} onChange={(v) => setF((a) => ({ ...a, valor_estimado: v }))} /></Campo>
          <Campo id="d-previsao" rotulo="Previsão de fechar"><Input id="d-previsao" type="date" value={f.data_fechamento_prevista} onChange={(e) => setF({ ...f, data_fechamento_prevista: e.target.value })} /></Campo>
        </Grid>
        <Inline gap={2}>
          <Checkbox id="d-confirmado" checked={f.valor_confirmado} onCheckedChange={(v) => setF({ ...f, valor_confirmado: v === true })} />
          <Label htmlFor="d-confirmado">O cliente confirmou este valor</Label>
        </Inline>
        <Campo id="d-dono" rotulo="Responsável"><Escolha id="d-dono" valor={f.owner_user_id} opcoes={equipe} aoMudar={(v) => setF({ ...f, owner_user_id: v })} /></Campo>
        <Campo id="d-indicou" rotulo="Indicado por (opcional)" ajuda="Um cliente seu que trouxe este contato."><CustomerSearchAutocomplete defaultName={n.indicado_por ?? ''} onSelect={(c) => setF((a) => ({ ...a, indicado_por_id: c.id }))} onClear={() => setF((a) => ({ ...a, indicado_por_id: null }))} /></Campo>
      </Stack>
    </CrmGaveta>
  );
}

/** Ramo, porte e pressa servem para todo negócio; as outras perguntas são as que a empresa escreveu para o ramo. */
export function PerguntasDoNegocio({ n, ramos, perguntas, podeEditar }: { n: NegocioCompleto; ramos: Record<string, string>; perguntas: PerguntasDoRamo; podeEditar: boolean }) {
  const { ocupado, enviar } = useEnviar();
  const [aberto, setAberto] = useState(false);
  const [q, setQ] = useState<Record<string, string>>(n.qualificacao);
  const listaRamos = opcoesDe(ramos).filter((r) => r.value !== 'geral').concat({ value: 'outro', label: 'Outro' });
  const doRamo = (r?: string) => perguntas.filter((p) => p.ramo === 'geral' || p.ramo === r).flatMap((p) => p.perguntas);
  const nome = (l: Opcao[], v?: string) => l.find((o) => o.value === v)?.label ?? v ?? 'Sem resposta';
  const abrir = () => { setQ(n.qualificacao); setAberto(true); };
  return (
    <CrmCartao data-contract="negocio-perguntas" titulo="Sobre a empresa" acao={podeEditar ? <Button variant="outline" size="sm" className={CRM_BOTAO} onClick={abrir}>Responder</Button> : undefined}>
      <CrmMini linhas={[
        ['Ramo', nome(listaRamos, n.qualificacao.ramo)], ['Tamanho', nome(opcoesDe(PORTES), n.qualificacao.porte)], ['Quando quer', nome(opcoesDe(URGENCIAS), n.qualificacao.urgencia)],
        ...doRamo(n.qualificacao.ramo).map((p) => [p.texto, n.qualificacao[p.chave] || 'Sem resposta']),
      ]} />
      {aberto && (
        <CrmGaveta titulo="Sobre a empresa" subtitulo="As respostas ajudam a escolher o vendedor, a proposta e o roteiro de implantação." onFechar={() => setAberto(false)}
          rodape={<><Button variant="outline" onClick={() => setAberto(false)}>Cancelar</Button><Button disabled={ocupado} onClick={() => enviar('patch', `/crm/negocios/${n.id}`, { versao: n.versao, qualificacao: q }, () => setAberto(false))}>{ocupado ? 'Salvando…' : 'Salvar'}</Button></>}>
          <Stack gap={4} className="px-[18px] pb-4">
            <Campo id="q-ramo" rotulo="Ramo"><Escolha id="q-ramo" valor={q.ramo ?? ''} vazio="Ainda não sei" opcoes={listaRamos} aoMudar={(v) => setQ({ ...q, ramo: v })} /></Campo>
            <Campo id="q-porte" rotulo="Quantas pessoas trabalham lá"><Escolha id="q-porte" valor={q.porte ?? ''} vazio="Ainda não sei" opcoes={opcoesDe(PORTES)} aoMudar={(v) => setQ({ ...q, porte: v })} /></Campo>
            <Campo id="q-urgencia" rotulo="Quando quer começar"><Escolha id="q-urgencia" valor={q.urgencia ?? ''} vazio="Ainda não sei" opcoes={opcoesDe(URGENCIAS)} aoMudar={(v) => setQ({ ...q, urgencia: v })} /></Campo>
            {doRamo(q.ramo).map((p) => <Campo key={p.chave} id={`q-${p.chave}`} rotulo={p.texto}><Input id={`q-${p.chave}`} maxLength={300} value={q[p.chave] ?? ''} onChange={(e) => setQ({ ...q, [p.chave]: e.target.value })} /></Campo>)}
          </Stack>
        </CrmGaveta>
      )}
    </CrmCartao>
  );
}

const PESSOA: Pessoa = { nome: '', papel: 'decide', email: '', telefone: '' };

export function PessoasDoNegocio({ negocioId, versao, pessoas, podeEditar }: { negocioId: number; versao: number; pessoas: Pessoa[]; podeEditar: boolean }) {
  const { ocupado, erros, enviar } = useEnviar();
  const [lista, setLista] = useState<Pessoa[] | null>(null);
  const muda = (i: number, x: Partial<Pessoa>) => setLista((l) => (l ?? []).map((p, j) => (j === i ? { ...p, ...x } : p)));
  return (
    <CrmCartao data-contract="negocio-pessoas" titulo="Pessoas" acao={podeEditar ? <Button variant="outline" size="sm" className={CRM_BOTAO} onClick={() => setLista(pessoas.length ? pessoas : [PESSOA])}>{pessoas.length ? 'Editar' : 'Acrescentar'}</Button> : undefined}>
      {pessoas.length === 0 ? <p className="m-0 text-sm text-muted-foreground">Quem decide a compra? Anote aqui.</p> : (
        <ul className="m-0 list-none divide-y divide-border p-0">
          {pessoas.map((p) => (
            <li key={p.id ?? p.nome} className="py-2 text-sm"><span className="font-medium">{p.nome}</span> <span className="text-muted-foreground">· {PAPEIS[p.papel]}</span>
              {(p.telefone || p.email) && <span className="block text-xs text-muted-foreground">{[p.telefone, p.email].filter(Boolean).join(' · ')}</span>}</li>
          ))}
        </ul>
      )}
      {lista && (
        <CrmGaveta titulo="Pessoas do negócio" onFechar={() => setLista(null)}
          rodape={<><Button variant="outline" onClick={() => setLista(null)}>Cancelar</Button><Button disabled={ocupado || lista.some((p) => !p.nome.trim())} onClick={() => enviar('put', `/crm/negocios/${negocioId}/pessoas`, { versao, pessoas: lista.map((p) => ({ ...p, email: p.email || null, telefone: p.telefone || null })) }, () => setLista(null))}>{ocupado ? 'Salvando…' : 'Salvar'}</Button></>}>
          <Stack gap={5} className="px-[18px] pb-4">
            {lista.map((p, i) => (
              <Stack key={i} gap={3} className="rounded-lg border p-3">
                <Grid cols={2} gap={3}>
                  <Campo id={`p-nome-${i}`} rotulo="Nome" erro={erros[`pessoas.${i}.nome`]}><Input id={`p-nome-${i}`} maxLength={120} value={p.nome} onChange={(e) => muda(i, { nome: e.target.value })} /></Campo>
                  <Campo id={`p-papel-${i}`} rotulo="Papel"><Escolha id={`p-papel-${i}`} valor={p.papel} opcoes={opcoesDe(PAPEIS)} aoMudar={(v) => muda(i, { papel: v })} /></Campo>
                  <Campo id={`p-tel-${i}`} rotulo="Telefone"><Input id={`p-tel-${i}`} inputMode="tel" maxLength={30} value={p.telefone ?? ''} onChange={(e) => muda(i, { telefone: e.target.value })} /></Campo>
                  <Campo id={`p-email-${i}`} rotulo="E-mail" erro={erros[`pessoas.${i}.email`]}><Input id={`p-email-${i}`} type="email" maxLength={160} value={p.email ?? ''} onChange={(e) => muda(i, { email: e.target.value })} /></Campo>
                </Grid>
                <Button variant="ghost" size="sm" className={`${CRM_BOTAO} self-start`} onClick={() => setLista(lista.filter((_, j) => j !== i))}><Trash2 aria-hidden /> Tirar</Button>
              </Stack>
            ))}
            <Button variant="outline" size="sm" className="self-start" disabled={lista.length >= 20} onClick={() => setLista([...lista, PESSOA])}><Plus aria-hidden /> Outra pessoa</Button>
          </Stack>
        </CrmGaveta>
      )}
    </CrmCartao>
  );
}
