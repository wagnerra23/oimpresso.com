// O que está ligado no atendimento desta empresa. Tudo nasce desligado; aqui o dono decide (US-WA-335).
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { toast } from 'sonner';
import { Inline, Stack } from '@/Components/layout';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { Escolher } from '../../CaixaUnificada/_components/Escolher';
import { lerFaixas } from './horario';

export interface Funcao { chave: string; rotulo: string; ligada: boolean; manda_mensagem: boolean }
type Faixas = Record<string, [string, string][]>;
export interface AjustesDoAtendimento {
  horario: Faixas | []; texto_fora_do_horario: string; texto_do_aviso: string; texto_do_chamado: string; horas_do_aviso: number; horas_para_encerrar: number; minutos_de_aviso: number; nota_baixa: number;
  supervisor_id: number | null; em_treinamento: number[]; assuntos: string[]; formularios: Record<string, string[]> | []; artigos_codigo: string | null; horas_do_chamado: Record<string, number>; dias_de_silencio: number;
  meses_para_rever: number; robo_canais: number[];
}
const ROTULO = 'text-xs text-muted-foreground';
const DIAS = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];
const linhas = (t: string) => t.split('\n').map(l => l.trim()).filter(Boolean);

export default function Ajustes({ funcoes, ajustes, equipe, envioTravado = false, canais = [] }: { funcoes: Funcao[]; ajustes: AjustesDoAtendimento; equipe: { id: number; nome: string }[]; envioTravado?: boolean; canais?: { id: number; nome: string }[] }) {
  const [ligadas, setLigadas] = useState(funcoes.filter(f => f.ligada).map(f => f.chave));
  const [a, setA] = useState(ajustes);
  const gravado: Faixas = Array.isArray(ajustes.horario) ? {} : ajustes.horario;
  const [horario, setHorario] = useState(DIAS.map((_, d) => (gravado[d] ?? []).map(f => f.join('-')).join(', ')));
  const [assuntos, setAssuntos] = useState(ajustes.assuntos.join('\n'));
  const forms = Array.isArray(ajustes.formularios) ? {} : ajustes.formularios;
  const [campos, setCampos] = useState(Object.entries(forms).map(([k, v]) => `${k}: ${v.join(', ')}`).join('\n'));
  const [salvando, setSalvando] = useState(false);

  function salvar() {
    const faixas: Faixas = {};
    for (const [d, texto] of horario.entries()) {
      const f = lerFaixas(texto);
      if (f === null) { toast.error(`Confira o horário de ${DIAS[d]!.toLowerCase()}. Exemplo: 8:00-12:00, 13:00-18:00`); return; }
      if (f.length > 0) faixas[d] = f;
    }
    const formularios = Object.fromEntries(linhas(campos).map(l => l.split(':')).filter(p => p.length === 2).map(([k, v]) => [k!.trim(), v!.split(',').map(x => x.trim()).filter(Boolean)]));
    const { artigos_codigo: _codigo, ...editaveis } = a;
    setSalvando(true);
    router.post(route('atendimento.painel.configurar'), { funcoes: ligadas, ajustes: { ...editaveis, horario: faixas, assuntos: linhas(assuntos), formularios } } as never, {
      preserveScroll: true,
      onSuccess: () => { toast.success('Salvo.'); },
      onError: e => { toast.error(Object.values(e)[0] ?? 'Confira os campos.'); },
      onFinish: () => setSalvando(false),
    });
  }

  const texto = (campo: 'texto_fora_do_horario' | 'texto_do_aviso' | 'texto_do_chamado', rotulo: string) => (
    <Stack gap={1}><Label htmlFor={`ajuste-${campo}`} className={ROTULO}>{rotulo}</Label><Textarea id={`ajuste-${campo}`} rows={2} value={a[campo]} onChange={e => setA({ ...a, [campo]: e.target.value })} /></Stack>
  );
  const numero = (campo: 'horas_do_aviso' | 'horas_para_encerrar' | 'minutos_de_aviso' | 'nota_baixa' | 'dias_de_silencio' | 'meses_para_rever', rotulo: string) => (
    <Stack gap={1}><Label htmlFor={`ajuste-${campo}`} className={ROTULO}>{rotulo}</Label><div className="w-28"><Input id={`ajuste-${campo}`} type="number" min={1} value={a[campo]} onChange={e => setA({ ...a, [campo]: Number(e.target.value) })} /></div></Stack>
  );
  const on = (c: string) => ligadas.includes(c);

  return (
    <Stack gap={4}>
      {envioTravado && (
        <Alert data-testid="painel-envio-travado">
          <Lock />
          <AlertTitle className="line-clamp-none">O envio automático a clientes está travado</AlertTitle>
          <AlertDescription>As funções que mandam mensagem podem ser ligadas, mas nada sai até o administrador do sistema liberar.</AlertDescription>
        </Alert>
      )}
      <ul data-testid="painel-funcoes">
        {funcoes.map(f => (
          <li key={f.chave} className="flex flex-wrap items-center gap-x-3 gap-y-1 border-t py-2 text-sm first:border-t-0">
            <Switch checked={on(f.chave)} onCheckedChange={v => setLigadas(v ? [...ligadas, f.chave] : ligadas.filter(x => x !== f.chave))} aria-label={f.rotulo} data-testid={`painel-funcao-${f.chave}`} />
            <span className="min-w-0 flex-1 basis-48">{f.rotulo}</span>
            {f.manda_mensagem && <Badge variant="outline" className="max-sm:ml-11">Manda mensagem ao cliente</Badge>}
          </li>
        ))}
      </ul>

      <Stack gap={1}>
        <b className="text-sm font-medium">Horário de atendimento</b>
        <p className="text-xs text-muted-foreground">Vazio em todos os dias: vale o expediente cadastrado no RH.</p>
        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">{DIAS.map((d, i) => <Stack key={d} gap={1}><Label htmlFor={`horario-${i}`} className={ROTULO}>{d}</Label><Input id={`horario-${i}`} value={horario[i]} placeholder="Fechado" onChange={e => setHorario(horario.map((h, j) => (j === i ? e.target.value : h)))} /></Stack>)}</div>
      </Stack>

      <div className="grid gap-3 lg:grid-cols-2">
        <Stack gap={1}><Label htmlFor="ajuste-assuntos" className={ROTULO}>Assuntos, um por linha</Label><Textarea id="ajuste-assuntos" rows={5} value={assuntos} onChange={e => setAssuntos(e.target.value)} /></Stack>
        <Stack gap={1}><Label htmlFor="ajuste-campos" className={ROTULO}>Campos para encerrar, por assunto</Label><Textarea id="ajuste-campos" rows={5} value={campos} onChange={e => setCampos(e.target.value)} placeholder="Nota fiscal: Número da rejeição, Versão" /></Stack>
        {on('fora_do_horario') && texto('texto_fora_do_horario', 'Fora do horário')}
        {on('encerrar_parada') && texto('texto_do_aviso', 'Aviso antes de encerrar')}
        {on('aviso_do_chamado') && texto('texto_do_chamado', 'Chamado concluído')}
      </div>

      <Inline gap={3} wrap align="end">
        <Stack gap={1}><Label className={ROTULO}>Supervisor</Label><Escolher className="w-52" valor={a.supervisor_id} onMudar={v => setA({ ...a, supervisor_id: v ? Number(v) : null })} vazio="Ninguém" rotulo="Supervisor" opcoes={equipe} /></Stack>
        {on('prazos') && numero('minutos_de_aviso', 'Avisar antes (min)')}
        {on('encerrar_parada') && numero('horas_do_aviso', 'Avisar após (horas)')}
        {on('encerrar_parada') && numero('horas_para_encerrar', 'Encerrar após (horas)')}
        {on('prazo_do_chamado') && [['4', 'Chamado que impede de trabalhar (horas)'], ['3', 'Que atrapalha muito (horas)'], ['2', 'Que atrapalha (horas)']].map(([g, rotulo]) => (
          <Stack key={g} gap={1}><Label htmlFor={`chamado-${g}`} className={ROTULO}>{rotulo}</Label><div className="w-28"><Input id={`chamado-${g}`} type="number" min={1} value={a.horas_do_chamado[g!] ?? ''} onChange={e => setA({ ...a, horas_do_chamado: { ...a.horas_do_chamado, [g!]: Number(e.target.value) } })} /></div></Stack>
        ))}
        {on('rever_artigos') && numero('meses_para_rever', 'Rever artigo após (meses)')}
        {numero('nota_baixa', 'Avisar nota até')}
        {numero('dias_de_silencio', 'Cliente em silêncio (dias)')}
      </Inline>

      {on('aprovacao') && (
        <Stack gap={1}>
          <b className="text-sm font-medium">Em treinamento</b>
          <Inline gap={3} wrap>{equipe.map(p => <Inline key={p.id} gap={1} align="center"><Checkbox id={`treino-${p.id}`} checked={a.em_treinamento.includes(p.id)} onCheckedChange={v => setA({ ...a, em_treinamento: v === true ? [...a.em_treinamento, p.id] : a.em_treinamento.filter(x => x !== p.id) })} /><Label htmlFor={`treino-${p.id}`}>{p.nome}</Label></Inline>)}</Inline>
        </Stack>
      )}
      {on('robo_de_ajuda') && (
        <Stack gap={1}>
          <b className="text-sm font-medium">Canais em que o assistente responde</b>
          <p className="text-xs text-muted-foreground">Ele só usa artigo aprovado com a etiqueta "publico". Sem canal marcado, não responde em nenhum.</p>
          <Inline gap={3} wrap>{canais.map(c => <Inline key={c.id} gap={1} align="center"><Checkbox id={`robo-${c.id}`} checked={a.robo_canais.includes(c.id)} onCheckedChange={v => setA({ ...a, robo_canais: v === true ? [...a.robo_canais, c.id] : a.robo_canais.filter(x => x !== c.id) })} /><Label htmlFor={`robo-${c.id}`}>{c.nome}</Label></Inline>)}</Inline>
        </Stack>
      )}
      {on('artigos_publicos') && ajustes.artigos_codigo && <p className="text-sm">Página de ajuda do cliente: <a className="text-primary hover:underline" href={route('atendimento.ajuda.index', ajustes.artigos_codigo)} target="_blank" rel="noreferrer">abrir</a>. Aparece o artigo aprovado com a etiqueta "publico".</p>}

      <Button className="self-start" onClick={salvar} disabled={salvando} data-testid="painel-salvar">{salvando ? 'Salvando…' : 'Salvar'}</Button>
    </Stack>
  );
}
