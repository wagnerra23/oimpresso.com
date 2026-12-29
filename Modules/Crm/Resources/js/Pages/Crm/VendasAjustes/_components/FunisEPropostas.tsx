// Funis da empresa, tabela de preços, limite de desconto, mensagens, perguntas e regras (US-CRM-101, 104, 106 e 108).

import { useState } from 'react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { CRM_BOTAO, CrmCartao, CrmGaveta, CrmPilula } from '../../_components/CrmBlocos';
import { Campo, Escolha } from '../../_components/vendas';
import { brl, opcoesDe, useEnviar, type Opcao } from '../../_components/vendasUtil';
import { Marcar, Salvar } from './Vendedores';
import type { Ajustes, Funil, Preco } from './tipos';

export function Funis({ funis, campos, usos }: { funis: Funil[]; campos: Record<string, string>; usos: Record<string, string> }) {
  const [editando, setEditando] = useState<Funil | null>(null);
  const { pedir, dialogo } = useConfirmarAcao();
  const { ocupado, enviar } = useEnviar();
  return (
    <CrmCartao data-contract="ajustes-funis" titulo="Funis" acao={<Button size="sm" className={CRM_BOTAO} onClick={() => setEditando({ id: null, nome: '', uso: 'venda', etapas: funis[0]!.etapas.filter((e) => !e.terminal).map((e) => ({ ...e, id: '', chance: e.probabilidade * 100 })) })}><Plus aria-hidden /> Funil</Button>}>
      <ul className="m-0 list-none divide-y divide-border p-0">
        {funis.map((f) => (
          <Inline asChild key={f.id ?? 'padrao'} justify="between" align="start" gap={3} wrap className="py-3"><li>
            <span className="min-w-0 flex-1"><Inline gap={2} wrap><span className="text-sm font-medium">{f.nome}</span><CrmPilula>{f.id === null ? 'do sistema' : usos[f.uso]}</CrmPilula></Inline><span className="mt-1 block text-xs text-muted-foreground">{f.etapas.map((e) => e.rotulo).join(', ')}</span></span>
            {f.id !== null && <Inline gap={1}><Button variant="outline" size="sm" className={CRM_BOTAO} onClick={() => setEditando(f)}>Editar</Button>
              <Button variant="ghost" size="sm" className={CRM_BOTAO} disabled={ocupado} onClick={() => pedir({ titulo: `Encerrar o funil ${f.nome}?`, descricao: 'Ele some da lista. Funil com negócio aberto não encerra: mova os negócios antes.', rotuloConfirmar: 'Encerrar', onConfirmar: () => enviar('delete', `/crm/vendas/ajustes/funis/${f.id}`) })}>Encerrar</Button></Inline>}
          </li></Inline>
        ))}
      </ul>
      {dialogo}
      {editando && <EditarFunil f={editando} campos={campos} usos={usos} onFechar={() => setEditando(null)} />}
    </CrmCartao>
  );
}

function EditarFunil({ f, campos, usos, onFechar }: { f: Funil; campos: Record<string, string>; usos: Record<string, string>; onFechar: () => void }) {
  const { ocupado, erros, enviar } = useEnviar();
  const [nome, setNome] = useState(f.nome);
  const [uso, setUso] = useState(f.uso);
  const [et, setEt] = useState(f.etapas.filter((e) => !e.terminal).map((e) => ({ id: e.id, rotulo: e.rotulo, chance: e.chance ?? Math.round(e.probabilidade * 100), prazo_dias: e.prazo_dias, obrigatorios: e.obrigatorios ?? [] })));
  const muda = (i: number, x: Partial<(typeof et)[number]>) => setEt(et.map((e, j) => (j === i ? { ...e, ...x } : e)));
  const troca = (i: number, j: number) => { const n = [...et]; [n[i], n[j]] = [n[j]!, n[i]!]; setEt(n); };
  return (
    <CrmGaveta titulo={f.id === null ? 'Novo funil' : 'Editar funil'} subtitulo="Ganho e Perdido entram sozinhos no fim." onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || !nome.trim() || et.some((e) => !e.rotulo.trim())} onClick={() => enviar('post', `/crm/vendas/ajustes/funis${f.id ? `/${f.id}` : ''}`, { nome, uso, etapas: et }, onFechar)}>{ocupado ? 'Salvando…' : 'Salvar'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        <Grid cols={2} gap={3}>
          <Campo id="fn-nome" rotulo="Nome" erro={erros.nome}><Input id="fn-nome" maxLength={80} value={nome} onChange={(e) => setNome(e.target.value)} /></Campo>
          <Campo id="fn-uso" rotulo="Para que serve"><Escolha id="fn-uso" valor={uso} opcoes={opcoesDe(usos)} aoMudar={setUso} /></Campo>
        </Grid>
        {et.map((e, i) => (
          <Stack key={i} gap={3} className="rounded-lg border p-3">
            <Inline gap={1} align="end"><div className="flex-1"><Campo id={`fe-${i}`} rotulo={`Etapa ${i + 1}`}><Input id={`fe-${i}`} maxLength={40} value={e.rotulo} onChange={(x) => muda(i, { rotulo: x.target.value })} /></Campo></div>
              <Button variant="ghost" size="icon" aria-label={`Subir ${e.rotulo}`} disabled={i === 0} onClick={() => troca(i, i - 1)}><ArrowUp aria-hidden /></Button>
              <Button variant="ghost" size="icon" aria-label={`Descer ${e.rotulo}`} disabled={i === et.length - 1} onClick={() => troca(i, i + 1)}><ArrowDown aria-hidden /></Button>
              <Button variant="ghost" size="icon" aria-label={`Tirar ${e.rotulo}`} disabled={et.length === 1} onClick={() => setEt(et.filter((_, j) => j !== i))}><Trash2 aria-hidden /></Button></Inline>
            <Grid cols={2} gap={3}>
              <Campo id={`fc-${i}`} rotulo="Chance de fechar (%)"><Input id={`fc-${i}`} type="number" min={0} max={100} value={e.chance} onChange={(x) => muda(i, { chance: Number(x.target.value) })} /></Campo>
              <Campo id={`fp-${i}`} rotulo="Prazo em dias (0 = sem)"><Input id={`fp-${i}`} type="number" min={0} max={365} value={e.prazo_dias} onChange={(x) => muda(i, { prazo_dias: Number(x.target.value) })} /></Campo>
            </Grid>
            <Marcar rotulo="Para entrar, precisa ter" opcoes={opcoesDe(campos)} valor={e.obrigatorios} aoMudar={(v) => muda(i, { obrigatorios: v })} />
          </Stack>
        ))}
        <Button variant="outline" size="sm" className="self-start" disabled={et.length >= 12} onClick={() => setEt([...et, { id: '', rotulo: '', chance: 50, prazo_dias: 0, obrigatorios: [] }])}><Plus aria-hidden /> Etapa</Button>
      </Stack>
    </CrmGaveta>
  );
}

export function TabelaDePrecos({ tabela }: { tabela: Preco[] }) {
  const [editando, setEditando] = useState<Omit<Preco, 'id'> & { id: number | null } | null>(null);
  const { ocupado, erros, enviar } = useEnviar();
  const p = editando;
  const grava = (ativo: boolean) => p && enviar('post', `/crm/vendas/ajustes/precos${p.id ? `/${p.id}` : ''}`, { ...p, preco: Math.round(p.preco * 100) / 100, ativo }, () => setEditando(null));
  return (
    <CrmCartao data-contract="ajustes-precos" titulo="Tabela de preços" acao={<Button size="sm" className={CRM_BOTAO} onClick={() => setEditando({ id: null, nome: '', tipo: 'mensal', preco: 0, horas: null })}><Plus aria-hidden /> Item</Button>}>
      {tabela.length === 0 && <p className="m-0 text-sm text-muted-foreground">Nenhum item. Cadastre aqui o que entra nas propostas.</p>}
      <ul className="m-0 list-none divide-y divide-border p-0">
        {tabela.map((t) => <Inline asChild key={t.id} justify="between" gap={3} className="py-2.5"><li><span className="min-w-0 text-sm"><span className="font-medium">{t.nome}</span><span className="block text-xs text-muted-foreground tabular-nums">{brl(t.preco)} {t.tipo === 'mensal' ? 'por mês' : 'uma vez'}{t.horas ? ` · ${t.horas} horas` : ''}</span></span><Button variant="outline" size="sm" className={CRM_BOTAO} aria-label={`Editar ${t.nome}`} onClick={() => setEditando(t)}>Editar</Button></li></Inline>)}
      </ul>
      {p && (
        <CrmGaveta titulo={p.id ? 'Editar item' : 'Novo item'} subtitulo="O preço novo vale para as próximas propostas. As já feitas ficam como estão." onFechar={() => setEditando(null)}
          rodape={<>{p.id && <Button variant="ghost" disabled={ocupado} onClick={() => grava(false)}>Tirar da tabela</Button>}<Button disabled={ocupado || !p.nome.trim()} onClick={() => grava(true)}>{ocupado ? 'Salvando…' : 'Salvar'}</Button></>}>
          <Stack gap={4} className="px-[18px] pb-4">
            <Campo id="tp-nome" rotulo="Nome" erro={erros.nome}><Input id="tp-nome" maxLength={120} value={p.nome} onChange={(e) => setEditando({ ...p, nome: e.target.value })} /></Campo>
            <Grid cols={2} gap={3}>
              <Campo id="tp-tipo" rotulo="Cobrança"><Escolha id="tp-tipo" valor={p.tipo} opcoes={[{ value: 'mensal', label: 'Por mês' }, { value: 'unico', label: 'Uma vez' }]} aoMudar={(v) => setEditando({ ...p, tipo: v as Preco['tipo'] })} /></Campo>
              <Campo id="tp-preco" rotulo="Preço (R$)" erro={erros.preco}><NumericInputPtBR id="tp-preco" value={p.preco} onChange={(v) => setEditando((a) => (a ? { ...a, preco: v } : a))} /></Campo>
              {p.tipo === 'unico' && <Campo id="tp-horas" rotulo="Horas de trabalho"><Input id="tp-horas" type="number" min={0} max={9999} value={p.horas ?? ''} onChange={(e) => setEditando({ ...p, horas: e.target.value === '' ? null : Number(e.target.value) })} /></Campo>}
            </Grid>
          </Stack>
        </CrmGaveta>
      )}
    </CrmCartao>
  );
}

export function LimiteDeDesconto({ ajustes, equipe }: { ajustes: Ajustes; equipe: Opcao[] }) {
  const [d, setD] = useState(ajustes.desconto);
  return (
    <CrmCartao data-contract="ajustes-desconto" titulo="Desconto">
      <Stack gap={3}>
        <Grid fit="xs" gap={3} className="max-w-xl">
          <Campo id="ds-1" rotulo="Uma aprovação acima de (%)" ajuda="Quem gerencia vendas aprova."><NumericInputPtBR id="ds-1" value={d.limite} onChange={(v) => setD({ ...d, limite: v })} /></Campo>
          <Campo id="ds-2" rotulo="Duas aprovações acima de (%)" ajuda="Precisa também de uma das pessoas abaixo."><NumericInputPtBR id="ds-2" value={d.limite_2} onChange={(v) => setD({ ...d, limite_2: v })} /></Campo>
        </Grid>
        <Marcar rotulo="Quem dá a segunda aprovação" opcoes={equipe} valor={d.aprovadores_2.map(String)} aoMudar={(v) => setD({ ...d, aprovadores_2: v.map(Number) })} />
        <Salvar chave="desconto" valor={d} desligado={d.limite_2 < d.limite} />
      </Stack>
    </CrmCartao>
  );
}

export function MensagensPorEtapa({ ajustes, funis }: { ajustes: Ajustes; funis: Funil[] }) {
  const [m, setM] = useState<Record<string, string>>(Array.isArray(ajustes.mensagens.por_etapa) ? {} : ajustes.mensagens.por_etapa);
  const etapas = [...new Map(funis.flatMap((f) => f.etapas.filter((e) => !e.terminal)).map((e) => [e.id, e.rotulo])).entries()];
  return (
    <CrmCartao data-contract="ajustes-mensagens" titulo="Mensagem pronta por etapa">
      <Stack gap={3}>
        <p className="m-0 text-sm text-muted-foreground">Aparece no negócio para o vendedor copiar. Escreva {'{nome}'} e {'{titulo}'} onde entram o cliente e o negócio. Em branco, vale o texto do sistema.</p>
        {etapas.map(([id, rotulo]) => <Campo key={id} id={`ms-${id}`} rotulo={rotulo}><Textarea id={`ms-${id}`} rows={2} maxLength={1000} value={m[id] ?? ''} onChange={(e) => setM({ ...m, [id]: e.target.value })} /></Campo>)}
        <Salvar chave="mensagens" valor={{ por_etapa: m }} />
      </Stack>
    </CrmCartao>
  );
}

export function PerguntasPorRamo({ ajustes, ramos }: { ajustes: Ajustes; ramos: Record<string, string> }) {
  const [t, setT] = useState<Record<string, string>>(Object.fromEntries(ajustes.perguntas.ramos.map((r) => [r.ramo, r.perguntas.map((p) => p.texto).join('\n')])));
  return (
    <CrmCartao data-contract="ajustes-perguntas" titulo="Perguntas por ramo">
      <Stack gap={3}>
        <p className="m-0 text-sm text-muted-foreground">Uma pergunta por linha. As de “Geral” valem para todos; ramo, porte e pressa o sistema já pergunta.</p>
        <Grid fit="md" gap={3}>{opcoesDe(ramos).map((r) => <Campo key={r.value} id={`pg-${r.value}`} rotulo={r.label}><Textarea id={`pg-${r.value}`} rows={4} value={t[r.value] ?? ''} onChange={(e) => setT({ ...t, [r.value]: e.target.value })} /></Campo>)}</Grid>
        <Salvar chave="perguntas" valor={{ ramos: Object.entries(t).filter(([, x]) => x.trim()).map(([ramo, x]) => ({ ramo, perguntas: x.split('\n') })) }} />
      </Stack>
    </CrmCartao>
  );
}

export function RoteirosDeDemonstracao({ ajustes, ramos }: { ajustes: Ajustes; ramos: Record<string, string> }) {
  const [ramo, setRamo] = useState('geral');
  const [t, setT] = useState<Record<string, { mostrar: string; nao_prometer: string }>>(Object.fromEntries(ajustes.roteiros.ramos.map((r) => [r.ramo, { mostrar: r.mostrar.join('\n'), nao_prometer: r.nao_prometer.join('\n') }])));
  const atual = t[ramo] ?? { mostrar: '', nao_prometer: '' };
  return (
    <CrmCartao data-contract="ajustes-roteiros" titulo="Roteiro da demonstração">
      <Stack gap={3}>
        <p className="m-0 text-sm text-muted-foreground">Aparece no negócio quando há demonstração marcada. Uma linha para cada ponto.</p>
        <div className="max-w-xs"><Campo id="rd-ramo" rotulo="Ramo"><Escolha id="rd-ramo" valor={ramo} opcoes={opcoesDe(ramos)} aoMudar={setRamo} /></Campo></div>
        <Grid fit="md" gap={3}>
          <Campo id="rd-mostrar" rotulo="Mostrar, nesta ordem"><Textarea id="rd-mostrar" rows={6} value={atual.mostrar} onChange={(e) => setT({ ...t, [ramo]: { ...atual, mostrar: e.target.value } })} /></Campo>
          <Campo id="rd-nao" rotulo="Não prometer"><Textarea id="rd-nao" rows={6} value={atual.nao_prometer} onChange={(e) => setT({ ...t, [ramo]: { ...atual, nao_prometer: e.target.value } })} /></Campo>
        </Grid>
        <Salvar chave="roteiros" valor={{ ramos: Object.entries(t).map(([r, x]) => ({ ramo: r, mostrar: x.mostrar.split('\n'), nao_prometer: x.nao_prometer.split('\n') })) }} />
      </Stack>
    </CrmCartao>
  );
}

export function RegrasAutomaticas({ ajustes, funis, quando, fazer }: { ajustes: Ajustes; funis: Funil[]; quando: Record<string, string>; fazer: Record<string, string> }) {
  const [l, setL] = useState(ajustes.regras.regras);
  const muda = (i: number, x: Partial<(typeof l)[number]>) => setL(l.map((r, j) => (j === i ? { ...r, ...x } : r)));
  const etapas = [...new Map(funis.flatMap((f) => f.etapas.filter((e) => !e.terminal)).map((e) => [e.id, e.rotulo])).entries()].map(([value, label]) => ({ value, label }));
  return (
    <CrmCartao data-contract="ajustes-regras" titulo="Regras automáticas">
      <Stack gap={3}>
        <p className="m-0 text-sm text-muted-foreground">A regra cria tarefa ou aviso para a equipe. Nenhuma manda mensagem ao cliente.</p>
        {l.map((r, i) => (
          <div key={i} className="grid items-end gap-3 rounded-lg border p-3 sm:grid-cols-2">
            <Campo id={`rg-q-${i}`} rotulo="Quando"><Escolha id={`rg-q-${i}`} valor={r.quando} opcoes={opcoesDe(quando)} aoMudar={(v) => muda(i, { quando: v })} /></Campo>
            {r.quando === 'etapa' && <Campo id={`rg-e-${i}`} rotulo="Etapa"><Escolha id={`rg-e-${i}`} valor={r.etapa} opcoes={etapas} aoMudar={(v) => muda(i, { etapa: v })} /></Campo>}
            <Campo id={`rg-f-${i}`} rotulo="Fazer"><Escolha id={`rg-f-${i}`} valor={r.fazer} opcoes={opcoesDe(fazer)} aoMudar={(v) => muda(i, { fazer: v })} /></Campo>
            <Campo id={`rg-t-${i}`} rotulo="Texto da tarefa ou do aviso"><Input id={`rg-t-${i}`} maxLength={191} value={r.titulo} onChange={(e) => muda(i, { titulo: e.target.value })} /></Campo>
            <Campo id={`rg-d-${i}`} rotulo="Vence em quantos dias"><Input id={`rg-d-${i}`} type="number" min={0} max={365} value={r.dias} onChange={(e) => muda(i, { dias: Number(e.target.value) })} /></Campo>
            <Button variant="ghost" size="sm" className={`${CRM_BOTAO} justify-self-start`} onClick={() => setL(l.filter((_, j) => j !== i))}><Trash2 aria-hidden /> Tirar regra</Button>
          </div>
        ))}
        <Button variant="outline" size="sm" className={`${CRM_BOTAO} self-start`} onClick={() => setL([...l, { quando: 'criado', etapa: '', fazer: 'tarefa', titulo: '', dias: 1 }])}><Plus aria-hidden /> Regra</Button>
        <Salvar chave="regras" valor={{ regras: l }} desligado={l.some((r) => !r.titulo.trim() || (r.quando === 'etapa' && !r.etapa))} />
      </Stack>
    </CrmCartao>
  );
}
