// Questionário pedido pela clínica, no portal (protótipo
// prototipo-ui/cowork/Wagner/prototipos/fisio/PacienteQuestionario.dc.html · US-FISIO-011).
//
// Uma frase por vez, botões grandes, barra de progresso e "voltar à frase anterior". O texto é o
// da versão brasileira validada, CONFERIDO pela responsável técnica (chega pronto do servidor; nada
// é escrito aqui). O paciente não vê a pontuação: quem lê o resultado é a fisio.
// "Pode parar e continuar depois": as respostas ficam no aparelho até o envio.
import { router } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { cn } from '@/Lib/utils';
import { enviar } from './portal';

export interface QuestionarioDoPortal {
  pedido_id: number;
  codigo: string;
  nome: string;
  tipo: 'escala' | 'sim_nao' | 'likert' | 'numerica' | 'atividades';
  instrucao: string | null;
  itens: { numero: number; texto: string }[];
  faixa_item: [number, number];
  inteiro: boolean;
  max_atividades: number | null;
  opcoes: Record<string, string> | null;
  ancoras: string[] | null;
  referencia: string | null;
}

type Respostas = Record<string, number>;
interface Atividade { descricao: string; nota: number | null }
interface Rascunho { i: number; respostas: Respostas; atividades: Atividade[] }

const chave = (token: string, pedido: number) => `fisio-portal-questionario:${token}:${pedido}`;

function lerRascunho(token: string, pedido: number): Rascunho | null {
  try {
    const bruto = window.localStorage.getItem(chave(token, pedido));
    return bruto ? (JSON.parse(bruto) as Rascunho) : null;
  } catch {
    return null;
  }
}
function guardarRascunho(token: string, pedido: number, r: Rascunho | null): void {
  try {
    if (r === null) window.localStorage.removeItem(chave(token, pedido));
    else window.localStorage.setItem(chave(token, pedido), JSON.stringify(r));
  } catch {
    // Sem armazenamento (aba anônima): segue sem rascunho.
  }
}

/** Valores que o paciente escolhe num item: rótulos da versão validada quando houver. */
function valores(q: QuestionarioDoPortal): { valor: number; rotulo: string }[] {
  if (q.tipo === 'sim_nao') return [{ valor: 1, rotulo: 'Sim' }, { valor: 0, rotulo: 'Não' }];
  const [min, max] = q.faixa_item;
  return Array.from({ length: max - min + 1 }, (_, k) => min + k).map((v) => ({ valor: v, rotulo: q.opcoes?.[String(v)] ?? String(v) }));
}

function Escolhas({ q, atual, onEscolher }: { q: QuestionarioDoPortal; atual: number | undefined; onEscolher: (v: number) => void }) {
  const opcoes = valores(q);
  const comRotulo = q.tipo === 'likert' || q.tipo === 'sim_nao';
  return (
    <div className="flex flex-col gap-2">
      <div className={cn('grid gap-2.5', q.tipo === 'sim_nao' ? 'grid-cols-2' : comRotulo ? 'grid-cols-1' : 'grid-cols-6')}>
        {opcoes.map((o) => (
          <button key={o.valor} type="button" aria-pressed={atual === o.valor} onClick={() => onEscolher(o.valor)}
            className={cn('rounded-lg border font-semibold', q.tipo === 'sim_nao' ? 'h-16 text-lg' : comRotulo ? 'min-h-14 px-4 py-3 text-left text-base' : 'h-12 font-mono text-base',
              atual === o.valor ? 'border-2 border-primary bg-primary/10 text-primary' : 'border-border bg-card')}>
            {o.rotulo}
          </button>
        ))}
      </div>
      {q.ancoras && q.ancoras.length === 2 && !comRotulo && (
        <div className="flex justify-between text-xs text-muted-foreground">
          <span>{q.faixa_item[0]} = {q.ancoras[0]}</span>
          <span>{q.faixa_item[1]} = {q.ancoras[1]}</span>
        </div>
      )}
    </div>
  );
}

function Atividades({ q, atividades, onMudar }: { q: QuestionarioDoPortal; atividades: Atividade[]; onMudar: (a: Atividade[]) => void }) {
  const [min, max] = q.faixa_item;
  const muda = (i: number, a: Partial<Atividade>) => onMudar(atividades.map((x, j) => (j === i ? { ...x, ...a } : x)));
  return (
    <div className="flex flex-col gap-4">
      {atividades.map((a, i) => (
        <div key={i} className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4">
          <Label htmlFor={`pq-ativ-${i}`}>Atividade {i + 1}</Label>
          <Input id={`pq-ativ-${i}`} value={a.descricao} maxLength={255} onChange={(e) => muda(i, { descricao: e.target.value })} />
          <span className="text-sm text-muted-foreground">Nota de {min} a {max}</span>
          <div className="grid grid-cols-6 gap-1.5">
            {Array.from({ length: max - min + 1 }, (_, k) => min + k).map((v) => (
              <button key={v} type="button" aria-pressed={a.nota === v} aria-label={`Atividade ${i + 1}: nota ${v}`} onClick={() => muda(i, { nota: v })}
                className={cn('h-11 rounded-lg border font-mono', a.nota === v ? 'border-2 border-primary bg-primary/10 font-semibold text-primary' : 'border-border bg-background')}>
                {v}
              </button>
            ))}
          </div>
        </div>
      ))}
      {atividades.length < (q.max_atividades ?? 5) && (
        <Button type="button" variant="outline" className="self-start" onClick={() => onMudar([...atividades, { descricao: '', nota: null }])}>
          Adicionar outra atividade
        </Button>
      )}
    </div>
  );
}

export function TelaQuestionario({ token, clinica, q, onVoltar }: { token: string; clinica: string | null; q: QuestionarioDoPortal; onVoltar: () => void }) {
  const inicial = lerRascunho(token, q.pedido_id);
  const [i, setI] = useState(inicial?.i ?? 1);
  const [respostas, setRespostas] = useState<Respostas>(inicial?.respostas ?? {});
  const [atividades, setAtividades] = useState<Atividade[]>(inicial?.atividades ?? [{ descricao: '', nota: null }]);
  const [fim, setFim] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const nome = clinica ?? 'A clínica';

  // Escala e atividades são uma pergunta só; os demais, uma frase por item.
  const umaTela = q.tipo === 'escala' || q.tipo === 'atividades';
  const total = umaTela ? 1 : q.itens.length;
  const respondidas = umaTela ? 0 : Math.min(i - 1, total);

  useEffect(() => {
    if (!fim) guardarRascunho(token, q.pedido_id, { i, respostas, atividades });
  }, [token, q.pedido_id, i, respostas, atividades, fim]);

  const mandar = async (finais: Respostas) => {
    setEnviando(true);
    setErro(null);
    const corpo = q.tipo === 'escala'
      ? { valor: finais['1'] }
      : q.tipo === 'atividades'
        ? { atividades: atividades.map((a) => ({ descricao: a.descricao.trim(), nota: a.nota })) }
        : { itens: finais };
    const r = await enviar('POST', `/fisio/p/${token}/questionarios/${q.pedido_id}`, { respostas: corpo });
    setEnviando(false);
    if (r.status === 201 || r.status === 409) {
      guardarRascunho(token, q.pedido_id, null);
      setFim(true);
      return;
    }
    setErro(r.status === 422 ? 'Falta responder alguma frase. Confira e tente de novo.' : 'Não deu para enviar agora. Confira a internet e tente de novo.');
  };

  const escolher = (v: number) => {
    const novas = { ...respostas, [String(umaTela ? 1 : (q.itens[i - 1]?.numero ?? i))]: v };
    setRespostas(novas);
    if (!umaTela) {
      if (i >= total) void mandar(novas);
      else setI(i + 1);
    }
  };

  if (fim) {
    return (
      <div className="flex flex-1 flex-col items-center justify-center gap-4 text-center" data-contract="fisio-portal-questionario-fim">
        <span className="flex size-20 items-center justify-center rounded-full bg-primary text-primary-foreground"><Check className="size-10" aria-hidden="true" /></span>
        <h1 className="text-2xl font-semibold">Respostas enviadas</h1>
        <p className="max-w-72 text-muted-foreground">{nome} vai ver as suas respostas antes da próxima consulta e conversar com você sobre elas.</p>
        <Button type="button" size="lg" className="h-14 w-full text-base" onClick={() => router.reload()}>Voltar para hoje</Button>
      </div>
    );
  }

  const item = umaTela ? q.itens[0] : q.itens[i - 1];
  const pergunta = q.tipo === 'escala' ? (item?.texto ?? q.instrucao) : q.instrucao;
  const atividadesProntas = atividades.length > 0 && atividades.every((a) => a.descricao.trim() !== '' && a.nota !== null);
  const pct = Math.round((respondidas / total) * 100);

  return (
    <div className="flex flex-1 flex-col gap-4" data-contract="fisio-portal-questionario">
      <header className="flex flex-col gap-2.5">
        <div className="flex items-center justify-between">
          <Button type="button" variant="outline" size="icon" className="size-11 rounded-full" aria-label="Voltar" onClick={onVoltar}><ArrowLeft aria-hidden="true" /></Button>
          {!umaTela && <span className="font-mono text-sm text-muted-foreground">frase {Math.min(i, total)} de {total}</span>}
        </div>
        {!umaTela && (
          <div className="h-1.5 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} aria-label="Andamento do questionário">
            <div className="h-1.5 bg-primary transition-[width]" style={{ width: `${pct}%` }} />
          </div>
        )}
      </header>

      <span className="text-sm text-muted-foreground">{q.nome}</span>
      {pergunta && <h1 className="text-xl font-semibold leading-snug">{pergunta}</h1>}

      {!umaTela && item && (
        <div className="flex min-h-28 flex-col justify-center rounded-lg border border-border bg-card px-4 py-5">
          <span className="text-lg font-medium leading-snug">{item.texto}</span>
        </div>
      )}

      {q.tipo === 'atividades' ? (
        <Atividades q={q} atividades={atividades} onMudar={setAtividades} />
      ) : (
        <Escolhas q={q} atual={respostas[String(item?.numero ?? 1)]} onEscolher={escolher} />
      )}

      {!umaTela && i > 1 && (
        <button type="button" onClick={() => setI(i - 1)} className="self-center py-2 text-sm text-muted-foreground underline">Voltar à frase anterior</button>
      )}
      {erro && <p className="text-sm text-destructive" role="alert">{erro}</p>}
      {umaTela && (
        <Button type="button" size="lg" className="h-14 text-base" disabled={enviando || (q.tipo === 'escala' ? respostas['1'] === undefined : !atividadesProntas)}
          onClick={() => void mandar(respostas)}>
          Enviar para {nome}
        </Button>
      )}
      {!umaTela && enviando && <p className="text-sm text-muted-foreground" role="status">Enviando…</p>}

      <p className="mt-auto text-xs text-muted-foreground">
        {q.referencia ? `Versão brasileira validada: ${q.referencia} ` : 'Versão brasileira validada. '}
        Se cansar, pode parar e continuar depois.
      </p>
    </div>
  );
}
