// @memcofre
//   tela: /fisio/questionarios
//   module: Fisio
//   stories: US-FISIO-011 (UC-FQC-01..05)
//   permissao: fisio.access (leitura) · escolher e colar o texto exigem fisio.editar
//
// Questionários da clínica (fonte: prototipo-ui/cowork/Wagner/prototipos/fisio/Questionarios.dc.html).
// O profissional escolhe quais questionários a clínica usa e, para mandar pelo link do paciente, cola o
// texto da versão brasileira validada e confirma que é o original — fica registrado quem e quando.
// O sistema só confere se o texto está completo; não escreve, não traduz e não interpreta o número
// (ADR 0437 §5 e §8). Aplicar ou pedir ao paciente acontece na ficha, aba Avaliação.
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import FisioAreaHeader from '../_components/FisioAreaHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { FieldError } from '@/Components/ui/field-state';
import { Textarea } from '@/Components/ui/textarea';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';

interface Referencia { tipo: 'original' | 'brasileira'; citacao: string; doi: string | null }
interface TextoDaClinica {
  instrucao: string | null;
  itens: Record<string, string>;
  opcoes: Record<string, string> | null;
  ancoras: string[] | null;
}
export interface InstrumentoCatalogo {
  codigo: string;
  nome: string;
  regiao: string;
  tipo: string;
  n_itens: number;
  faixa_item: [number, number];
  origem: string;
  pontuacao: string;
  faixa_escore: [number, number] | null;
  direcao: string | null;
  versao: string | null;
  texto_pendente: boolean;
  pronto_para_paciente: boolean;
  grupo: 'livre' | 'fibromialgia';
  liberado: boolean;
  ativo: boolean;
  licenca: string | null;
  conferido: { por: string; em: string | null } | null;
  texto: TextoDaClinica | null;
  referencias: Referencia[];
}
interface Props {
  instrumentos: InstrumentoCatalogo[];
  bloqueados: string[];
  pode_editar?: boolean;
}

const TIPOS_DO_PORTAL = ['escala', 'sim_nao', 'likert', 'numerica', 'atividades'];

const NOME_BLOQUEADO: Record<string, string> = {
  odi: 'Oswestry (ODI) — coluna lombar',
  ndi: 'NDI — coluna cervical',
  koos: 'KOOS — joelho',
  quickdash: 'QuickDASH — membro superior',
  dash: 'DASH — membro superior',
  womac: 'WOMAC — quadril e joelho',
};

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

async function chamar(metodo: 'PUT' | 'DELETE', url: string, corpo?: unknown) {
  const res = await fetch(url, {
    method: metodo,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: corpo === undefined ? undefined : JSON.stringify(corpo),
  });
  return { status: res.status, json: (await res.json().catch(() => ({}))) as { message?: string; errors?: Record<string, string[]> } };
}

const dataBr = (iso: string | null) => (iso ? new Date(`${iso}T12:00:00`).toLocaleDateString('pt-BR') : '');
const vaiPeloLink = (i: InstrumentoCatalogo) => i.origem !== 'profissional' && TIPOS_DO_PORTAL.includes(i.tipo);

function SituacaoTexto({ i }: { i: InstrumentoCatalogo }) {
  if (!i.ativo) return <Badge variant="outline" className="font-mono text-[11px] font-normal text-muted-foreground">não usado</Badge>;
  if (i.pronto_para_paciente) return <Badge variant="success" className="font-mono text-[11px] font-normal">vai pelo link</Badge>;
  if (!vaiPeloLink(i)) return <Badge variant="secondary" className="font-mono text-[11px] font-normal">na clínica</Badge>;
  return <Badge variant="outline" className="font-mono text-[11px] font-normal text-muted-foreground">sem texto</Badge>;
}

/** Colar o texto da versão BR validada e confirmar (UC-FQC-04). Uma frase por linha, na ordem do formulário. */
function EditorTexto({ i, onFim, onCancelar }: { i: InstrumentoCatalogo; onFim: () => void; onCancelar: () => void }) {
  const [instrucao, setInstrucao] = useState(i.texto?.instrucao ?? '');
  const [frases, setFrases] = useState(() => Object.keys(i.texto?.itens ?? {}).sort((a, b) => Number(a) - Number(b)).map((k) => i.texto?.itens[k] ?? '').join('\n'));
  const [min, max] = i.faixa_item;
  const valores = Array.from({ length: max - min + 1 }, (_, k) => min + k);
  const [opcoes, setOpcoes] = useState<Record<string, string>>(i.texto?.opcoes ?? {});
  const [ancoras, setAncoras] = useState<string[]>(i.texto?.ancoras ?? ['', '']);
  const [confirmo, setConfirmo] = useState(false);
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);
  const linhas = frases.split('\n').map((l) => l.trim()).filter(Boolean);
  const temFrases = i.n_itens > 0;
  const comAncoras = i.tipo === 'numerica' || i.tipo === 'escala';

  const salvar = async () => {
    setSalvando(true);
    setErro('');
    try {
      const r = await chamar('PUT', `/fisio/questionarios/${i.codigo}/texto`, {
        confirmo,
        instrucao: instrucao.trim() || null,
        itens: Object.fromEntries(linhas.map((l, k) => [String(k + 1), l])),
        opcoes: i.tipo === 'likert' ? opcoes : null,
        ancoras: comAncoras && (ancoras[0] || ancoras[1]) ? ancoras : null,
      });
      if (r.status === 200) onFim();
      else setErro(Object.values(r.json.errors ?? {})[0]?.[0] ?? r.json.message ?? 'Não foi possível salvar.');
    } catch {
      setErro('Sem conexão. O texto não foi salvo e continua aqui; tente de novo.');
    } finally {
      setSalvando(false);
    }
  };
  // Antes o editor fechava mesmo quando o servidor recusava, como se o texto tivesse saído.
  const remover = async () => {
    setSalvando(true);
    setErro('');
    try {
      const r = await chamar('DELETE', `/fisio/questionarios/${i.codigo}/texto`);
      if (r.status >= 200 && r.status < 300) onFim();
      else setErro(r.json.message ?? 'Não foi possível tirar o texto.');
    } catch {
      setErro('Sem conexão. O texto não foi tirado; tente de novo.');
    } finally {
      setSalvando(false);
    }
  };
  const { pedir, dialogo } = useConfirmarAcao();
  const pedirRemocao = () =>
    pedir({
      titulo: 'Tirar o texto deste questionário?',
      descricao: 'Ele deixa de ir pelo link do paciente até alguém colar e confirmar o texto de novo.',
      rotuloConfirmar: 'Tirar o texto',
      perigo: true,
      onConfirmar: () => void remover(),
    });

  return (
    <div className="mt-2 flex flex-col gap-3 rounded-lg border border-border bg-muted/30 p-3" data-contract="fisio-questionarios-editor-texto">
      <p className="text-xs text-muted-foreground">
        Cole o texto exatamente como está na versão brasileira validada. O sistema confere só se está completo; quem confirma responde pelo texto.
      </p>
      <div className="flex flex-col gap-1.5">
        <Label htmlFor={`tx-instr-${i.codigo}`}>Enunciado (o que o paciente lê antes){temFrases ? ' — opcional' : ''}</Label>
        <Textarea id={`tx-instr-${i.codigo}`} rows={2} value={instrucao} onChange={(e) => setInstrucao(e.target.value)} />
      </div>
      {temFrases && (
        <div className="flex flex-col gap-1.5">
          <Label htmlFor={`tx-frases-${i.codigo}`}>Frases, uma por linha, na ordem do formulário</Label>
          <Textarea id={`tx-frases-${i.codigo}`} rows={8} value={frases} onChange={(e) => setFrases(e.target.value)} className="font-mono text-xs" />
          <span className={`text-xs ${linhas.length === i.n_itens ? 'text-muted-foreground' : 'text-destructive'}`}>{linhas.length} de {i.n_itens} frases</span>
        </div>
      )}
      {i.tipo === 'likert' && (
        <fieldset className="grid gap-2 sm:grid-cols-5">
          <legend className="mb-1 text-sm">Rótulo de cada resposta</legend>
          {valores.map((v) => (
            <div key={v} className="flex flex-col gap-1">
              <Label htmlFor={`tx-op-${i.codigo}-${v}`}>{v}</Label>
              <Input id={`tx-op-${i.codigo}-${v}`} value={opcoes[String(v)] ?? ''} onChange={(e) => setOpcoes({ ...opcoes, [String(v)]: e.target.value })} />
            </div>
          ))}
        </fieldset>
      )}
      {comAncoras && (
        <div className="grid gap-2 sm:grid-cols-2">
          {[0, 1].map((k) => (
            <div key={k} className="flex flex-col gap-1">
              <Label htmlFor={`tx-anc-${i.codigo}-${k}`}>Rótulo do {k === 0 ? `mínimo (${min})` : `máximo (${max})`} — opcional</Label>
              <Input id={`tx-anc-${i.codigo}-${k}`} value={ancoras[k] ?? ''} onChange={(e) => setAncoras(ancoras.map((a, j) => (j === k ? e.target.value : a)))} />
            </div>
          ))}
        </div>
      )}
      <div className="flex items-start gap-2">
        <Checkbox id={`tx-confirmo-${i.codigo}`} checked={confirmo} onCheckedChange={(c) => setConfirmo(c === true)} className="mt-0.5" />
        <Label htmlFor={`tx-confirmo-${i.codigo}`} className="text-sm font-normal">Confirmo que é o texto da versão brasileira validada, sem alteração.</Label>
      </div>
      <FieldError>{erro || undefined}</FieldError>
      <div className="flex flex-wrap gap-2">
        <Button type="button" size="sm" disabled={!confirmo || salvando} onClick={() => void salvar()}>{salvando ? 'Salvando…' : 'Salvar texto'}</Button>
        <Button type="button" size="sm" variant="ghost" disabled={salvando} onClick={onCancelar}>Cancelar</Button>
        {i.texto && <Button type="button" size="sm" variant="ghost" className="sm:ml-auto" disabled={salvando} onClick={pedirRemocao}>Tirar o texto</Button>}
      </div>
      {dialogo}
    </div>
  );
}

function Linha({ i, podeEditar, ocupado = false, onAtivo }: { i: InstrumentoCatalogo; podeEditar: boolean; ocupado?: boolean; onAtivo: (codigo: string, ativo: boolean) => void }) {
  const [editando, setEditando] = useState(false);
  const br = i.referencias.find((r) => r.tipo === 'brasileira');
  const [titulo, ...resto] = i.nome.split(' — ');
  const detalhe = [
    `Pontuação: ${i.pontuacao}${i.direcao ? ` (${i.direcao})` : ''}`,
    i.versao ? `versão ${i.versao}` : null,
    br ? `Versão brasileira: ${br.citacao}${br.doi ? ` · DOI ${br.doi}` : ''}` : null,
    i.conferido ? `Texto confirmado por ${i.conferido.por}${i.conferido.em ? ` em ${dataBr(i.conferido.em)}` : ''}` : null,
    i.licenca ? `Licença: ${i.licenca}` : null,
  ].filter(Boolean).join(' · ');
  const fim = () => {
    setEditando(false);
    router.reload({ only: ['instrumentos'] });
  };
  return (
    <li className="flex flex-col gap-1 border-t border-border px-4 py-3" data-contract="fisio-questionarios-item">
      <div className="flex items-start gap-3">
        {podeEditar && i.liberado && (
          <Switch checked={i.ativo} disabled={ocupado} onCheckedChange={(v) => onAtivo(i.codigo, v)} aria-label={`Usar ${titulo} na clínica`} className="mt-0.5" />
        )}
        <div className="flex min-w-0 flex-1 flex-col">
          <span className="font-medium">{titulo}</span>
          <span className="text-xs text-muted-foreground">{[resto.join(' — '), i.regiao].filter(Boolean).join(' · ')}</span>
        </div>
        <SituacaoTexto i={i} />
      </div>
      <span className="text-xs leading-relaxed text-muted-foreground">{detalhe}.</span>
      {podeEditar && i.ativo && vaiPeloLink(i) && !editando && (
        <Button type="button" size="sm" variant="outline" className="self-start" onClick={() => setEditando(true)}>
          {i.texto ? 'Ver ou trocar o texto para o paciente' : 'Colar o texto para o paciente'}
        </Button>
      )}
      {editando && <EditorTexto i={i} onFim={fim} onCancelar={() => setEditando(false)} />}
    </li>
  );
}

function Grupo({ titulo, selo, nota, children, contrato }: { titulo: string; selo: ReactNode; nota: string; children: ReactNode; contrato: string }) {
  return (
    <Card data-contract={contrato} className="gap-0 overflow-hidden py-0">
      <div className="flex items-center gap-2 px-4 py-3">
        <h2 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{titulo}</h2>
        <span className="ml-auto">{selo}</span>
      </div>
      <ul className="flex flex-col">{children}</ul>
      <p className="border-t border-border px-4 py-2.5 text-xs text-muted-foreground">{nota}</p>
    </Card>
  );
}

export default function QuestionariosIndex({ instrumentos, bloqueados, pode_editar = false }: Props) {
  const [erro, setErro] = useState('');
  // Estado otimista do switch: muda na hora, fica travado enquanto grava e volta se der erro.
  const [pendente, setPendente] = useState<{ codigo: string; ativo: boolean } | null>(null);
  const livres = instrumentos.filter((i) => i.grupo === 'livre');
  const fibro = instrumentos.filter((i) => i.grupo === 'fibromialgia' && i.liberado);
  const pelaRede = instrumentos.filter((i) => i.pronto_para_paciente).length;

  // Escolha da clínica (UC-FQC-05): grava a lista inteira dos que ficam ligados.
  const mudarAtivo = async (codigo: string, ativo: boolean) => {
    const ativos = instrumentos.filter((i) => i.liberado && (i.codigo === codigo ? ativo : i.ativo)).map((i) => i.codigo);
    setErro('');
    setPendente({ codigo, ativo });
    try {
      const r = await chamar('PUT', '/fisio/questionarios/ativos', { ativos });
      if (r.status === 200) router.reload({ only: ['instrumentos'], onFinish: () => setPendente(null) });
      else { setPendente(null); setErro(r.json.message ?? 'Não foi possível salvar a escolha.'); }
    } catch {
      setPendente(null);
      setErro('Sem conexão. A escolha não foi salva; tente de novo.');
    }
  };
  const linha = (i: InstrumentoCatalogo) => {
    const otimista = pendente?.codigo === i.codigo ? { ...i, ativo: pendente.ativo } : i;
    return <Linha key={i.codigo} i={otimista} podeEditar={pode_editar} ocupado={pendente !== null} onAtivo={(c, v) => void mudarAtivo(c, v)} />;
  };

  return (
    <div data-screen-label="Fisio · Questionários">
      <FisioAreaHeader
        active="configuracoes"
        title="Questionários clínicos"
        subtitle="Você escolhe quais a clínica usa. Para ir pelo link do paciente, cole o texto da versão brasileira validada e confirme."
      />
      <div className="grid gap-4 p-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div className="flex flex-col gap-4">
          <FieldError>{erro || undefined}</FieldError>
          {pendente && <p role="status" className="text-sm text-muted-foreground">Salvando a escolha…</p>}
          <Grupo contrato="fisio-questionarios-livres" titulo="Liberados" selo={<Badge variant="success">uso livre</Badge>} nota="Ligados aparecem na ficha do paciente, aba Avaliação. Pelo link, só os que têm o texto confirmado.">
            {livres.map(linha)}
          </Grupo>
          {fibro.length > 0 && (
            <Grupo contrato="fisio-questionarios-fibromialgia" titulo="Fibromialgia · pesquisa" selo={<Badge variant="secondary">só em teste</Badge>}
              nota="Ligados em teste e desligados em produção até a licença ser confirmada. Os critérios ACR 2016 só registram as respostas, sem diagnóstico.">
              {fibro.map(linha)}
            </Grupo>
          )}
          <Grupo contrato="fisio-questionarios-bloqueados" titulo="Bloqueados" selo={<Badge variant="destructive">licença paga</Badge>} nota="Exigem licença comercial. Não aparecem na ficha e o sistema recusa resposta.">
            {bloqueados.map((c) => (
              <li key={c} className="border-t border-border px-4 py-2.5 text-sm text-muted-foreground">{NOME_BLOQUEADO[c] ?? c}</li>
            ))}
          </Grupo>
        </div>

        <aside className="flex flex-col gap-4">
          <Card data-contract="fisio-questionarios-como-responde">
            <CardHeader className="pb-2"><CardTitle className="text-base">Como o paciente responde</CardTitle></CardHeader>
            <CardContent className="flex flex-col gap-2 pt-0 text-sm text-muted-foreground">
              <p>Na ficha, aba Avaliação, você registra as respostas do formulário impresso ou pede para o paciente responder pelo link do portal.</p>
              <p>Pelo link, o paciente vê uma frase por vez e não vê a pontuação. O resultado aparece só para você.</p>
              <p>
                Vai pelo link o questionário ligado e com o texto da versão brasileira confirmado aqui.
                {pelaRede === 0 ? ' Hoje nenhum.' : ` Hoje: ${pelaRede}.`}
              </p>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4 text-sm text-muted-foreground">
              O sistema soma as respostas como uma calculadora. Não diz se o paciente melhorou nem sugere conduta: a decisão clínica é sua.
            </CardContent>
          </Card>
        </aside>
      </div>
    </div>
  );
}

QuestionariosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
