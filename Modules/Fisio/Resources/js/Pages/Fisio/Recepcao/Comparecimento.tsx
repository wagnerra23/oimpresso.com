// @memcofre
//   tela: /fisio/recepcao
//   module: Fisio
//   stories: US-FISIO-085 (UC-FRC-01..05)
//   permissao: fisio.recepcao (ou fisio.access) + pacote fisio_module
//
// Recepção: declaração de comparecimento sem abrir a ficha. Busca o paciente pelo nome, escolhe
// uma sessão ou um período e emite o PDF; reimprime as declarações já emitidas. Só nome, data e
// horário aparecem aqui — nada clínico (Res. CFM 2.381/2024, art. 4º, III: documento do setor
// administrativo). Protótipo: prototipo-ui/cowork/Wagner/prototipos/fisio/DocumentosClinica.dc.html
// (painel "Recepção"). Padrão de Tela PT-01 Lista (busca + lista + ação por linha).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { ExternalLink, FileText, Printer, Search, Send } from 'lucide-react';
import { FieldError } from '@/Components/ui/field-state';
import FisioAreaHeader from '../_components/FisioAreaHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Skeleton } from '@/Components/ui/skeleton';
import { relogioDaEmpresa } from '@/Lib/datetime-br';
import { enviar as requisitar, errosDe } from '../Public/_components/portal';
import type { DocumentoClinica, SessaoRealizada } from '../_components/DocumentosDaClinica';
import CamposDoModelo, { type CampoModelo } from '../_components/CamposDoModelo';

interface Props {
  filtros: { q: string };
  periodo: { de: string; ate: string };
  paciente: { id: number; nome: string } | null;
  /** Campos do modelo da declaração (US-FISIO-088): a recepção preenche ao emitir. */
  campos?: CampoModelo[];
  pacientes?: { id: number; nome: string }[];
  sessoes?: SessaoRealizada[];
  declaracoes?: DocumentoClinica[];
}

const quando = (iso: string | null) => (iso ? relogioDaEmpresa(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '');

function Emitir({ paciente, sessoes, periodo, campos }: { paciente: { id: number; nome: string }; sessoes: SessaoRealizada[]; periodo: Props['periodo']; campos: CampoModelo[] }) {
  const [valores, setValores] = useState<string[]>([]);
  const [acompanhante, setAcompanhante] = useState('');
  const [modo, setModo] = useState<'sessao' | 'periodo'>('sessao');
  const [de, setDe] = useState(periodo.de);
  const [ate, setAte] = useState(periodo.ate);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [ocupado, setOcupado] = useState<number | 'periodo' | null>(null);
  // Link visível depois de emitir: o navegador costuma bloquear o pop-up aberto depois de um await.
  const [emitida, setEmitida] = useState<string | null>(null);
  const invertido = de !== '' && ate !== '' && de > ate;

  const emitir = async (corpo: Record<string, unknown>, chave: number | 'periodo') => {
    setOcupado(chave);
    setErros({});
    setEmitida(null);
    try {
      const r = await requisitar('POST', '/fisio/recepcao/comparecimento', { paciente_id: paciente.id, tipo: 'comparecimento', ...(campos.length ? { campos: campos.map((_, n) => (valores[n] ?? '').trim()) } : {}), ...(acompanhante.trim() ? { acompanhante: acompanhante.trim() } : {}), ...corpo });
      if (r.status === 201) {
        const pdf = String(r.json.pdf ?? '');
        setEmitida(pdf || null);
        window.open(pdf, '_blank', 'noopener');
        router.reload({ only: ['declaracoes'] });
      } else {
        const e = errosDe(r.json);
        setErros(Object.keys(e).length ? e : { geral: 'Não foi possível emitir. Tente de novo.' });
      }
    } catch {
      setErros({ geral: 'Sem conexão. Tente de novo.' });
    } finally {
      setOcupado(null);
    }
  };

  return (
    <div className="flex flex-col gap-3" data-contract="fisio-recepcao-emitir">
      <CamposDoModelo campos={campos} valores={valores} setValores={setValores} erros={erros} prefixo="rec" />
      <div className="flex flex-col gap-1.5 sm:w-96">
        <Label htmlFor="rec-acompanhante">Acompanhante (opcional)</Label>
        <Input id="rec-acompanhante" maxLength={120} placeholder="Nome de quem acompanhou" value={acompanhante} onChange={(e) => setAcompanhante(e.target.value)} />
      </div>
      <Segmented aria-label="Uma sessão ou período" value={modo} onValueChange={(v) => v && setModo(v as 'sessao' | 'periodo')}
        options={[{ value: 'sessao', label: 'Uma sessão' }, { value: 'periodo', label: 'Período' }]} />
      {modo === 'sessao' ? (
        sessoes.length ? (
          <ul className="flex flex-col divide-y divide-border rounded-lg border border-border" data-contract="fisio-recepcao-sessoes">
            {sessoes.map((s) => (
              <li key={s.id} className="flex flex-wrap items-center gap-3 px-3 py-2">
                <span className="font-mono text-sm tabular-nums">{s.dia}</span>
                <span className="font-mono text-sm tabular-nums text-muted-foreground">{s.entrada} às {s.saida}</span>
                <Button size="sm" variant="outline" className="ml-auto" disabled={ocupado !== null} onClick={() => void emitir({ modo: 'sessao', atendimento_id: s.id }, s.id)}>
                  <FileText className="size-4" aria-hidden="true" /> {ocupado === s.id ? 'Emitindo…' : 'Emitir declaração'}
                </Button>
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm text-muted-foreground" data-contract="fisio-recepcao-sem-sessao">Nenhuma sessão realizada nos últimos 120 dias. Use o período para datas mais antigas.</p>
        )
      ) : (
        <div className="flex flex-wrap items-end gap-3">
          <div className="flex flex-col gap-1.5"><Label htmlFor="rec-de">De</Label><Input id="rec-de" type="date" value={de} onChange={(e) => setDe(e.target.value)} /></div>
          <div className="flex flex-col gap-1.5"><Label htmlFor="rec-ate">Até</Label><Input id="rec-ate" type="date" value={ate} min={de || undefined} onChange={(e) => setAte(e.target.value)}
            aria-invalid={invertido ? true : undefined} aria-describedby={invertido ? 'rec-periodo-erro' : undefined} /></div>
          <Button disabled={ocupado !== null || invertido} onClick={() => void emitir({ modo: 'periodo', de, ate }, 'periodo')}>
            <FileText className="size-4" aria-hidden="true" /> {ocupado === 'periodo' ? 'Emitindo…' : 'Emitir declaração do período'}
          </Button>
          <FieldError id="rec-periodo-erro" className="basis-full">{invertido ? 'A data "Até" precisa ser igual ou depois de "De".' : undefined}</FieldError>
        </div>
      )}
      <FieldError>{Object.values(erros).length > 0 ? (erros.geral ?? Object.values(erros)[0]) : undefined}</FieldError>
      {emitida && (
        <p role="status" className="flex flex-wrap items-center gap-2 text-sm">
          Declaração emitida.
          <a href={emitida} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline">
            <ExternalLink className="size-4" aria-hidden="true" /> Abrir a declaração
          </a>
        </p>
      )}
    </div>
  );
}

const MOTIVO: Record<string, string> = {
  ja_enviado_hoje: 'Já avisado hoje. Amanhã dá para avisar de novo.',
  sem_consentimento_whatsapp: 'O paciente não autorizou mensagens pelo WhatsApp.',
  sem_telefone: 'O paciente não tem celular com WhatsApp autorizado no cadastro.',
  paciente_bloqueado: 'Paciente bloqueado: nada foi enviado.',
  portal_indisponivel: 'Não foi possível gerar o link agora. Tente de novo.',
};

/** A recepção avisa o paciente pelo WhatsApp: o link do portal e, em outra mensagem, o código (o PDF fica atrás do PIN). */
function Avisar({ id }: { id: number }) {
  const [msg, setMsg] = useState<string | null>(null);
  const [manual, setManual] = useState<{ link: string; codigo: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const avisar = async () => {
    setOcupado(true); setMsg(null); setManual(null);
    try {
      const r = await requisitar('POST', `/fisio/recepcao/documentos/${id}/enviar`);
      const j = r.json as { modo?: string; erro?: string; wa_me?: { link: string; codigo: string } };
      if (r.status === 202) setMsg('Na fila: o paciente recebe o link e, depois, o código.');
      else if (r.status === 200 && j.modo === 'manual' && j.wa_me) setManual(j.wa_me);
      else setMsg(MOTIVO[j.erro ?? ''] ?? 'Não foi possível enviar. Tente de novo.');
    } catch {
      setMsg('Sem conexão. Tente de novo.');
    } finally {
      setOcupado(false);
    }
  };
  return (
    <>
      <Button size="sm" variant="outline" disabled={ocupado} onClick={() => void avisar()}><Send className="size-4" aria-hidden="true" /> WhatsApp</Button>
      {manual && (
        <span className="flex basis-full flex-wrap gap-2">
          <Button size="sm" variant="outline" asChild><a href={manual.link} target="_blank" rel="noopener noreferrer">1. Enviar o link</a></Button>
          <Button size="sm" variant="outline" asChild><a href={manual.codigo} target="_blank" rel="noopener noreferrer">2. Enviar o código</a></Button>
        </span>
      )}
      {msg && <span className="basis-full text-xs text-muted-foreground" role="status">{msg}</span>}
    </>
  );
}

export default function RecepcaoComparecimento({ filtros, periodo, paciente, campos, pacientes, sessoes, declaracoes }: Props) {
  const [q, setQ] = useState(filtros.q);
  const buscar = (e: FormEvent) => {
    e.preventDefault();
    router.get('/fisio/recepcao', { q }, { preserveState: true });
  };
  // Busca ao digitar (a partir de 2 letras, 350 ms depois da última tecla); o botão segue valendo.
  const primeira = useRef(true);
  useEffect(() => {
    if (primeira.current) { primeira.current = false; return; }
    const termo = q.trim();
    if (termo === filtros.q || (termo.length > 0 && termo.length < 2)) return;
    const t = window.setTimeout(() => router.get('/fisio/recepcao', { q: termo }, { preserveState: true, replace: true }), 350);
    return () => window.clearTimeout(t);
  }, [q]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <div data-screen-label="Fisio · Recepção">
      <FisioAreaHeader active="recepcao" title="Recepção" subtitle="Declaração de comparecimento — só nome, data e horário" />
      <div className="grid gap-4 p-4 lg:grid-cols-[minmax(0,20rem)_minmax(0,1fr)]">
        <Card>
          <CardContent className="flex flex-col gap-3 p-4">
            <form onSubmit={buscar} className="flex items-end gap-2" data-contract="fisio-recepcao-busca">
              <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                <Label htmlFor="rec-q">Paciente</Label>
                <Input id="rec-q" placeholder="Nome (2 letras ou mais)" value={q} onChange={(e) => setQ(e.target.value)} />
              </div>
              <Button type="submit" variant="outline" aria-label="Buscar"><Search className="size-4" aria-hidden="true" /></Button>
            </form>
            <Deferred data="pacientes" fallback={<Skeleton className="h-24 w-full" />}>
              {(pacientes ?? []).length ? (
                <ul className="flex flex-col" data-contract="fisio-recepcao-pacientes">
                  {(pacientes ?? []).map((p) => (
                    <li key={p.id}>
                      <button type="button" aria-current={paciente?.id === p.id ? 'true' : undefined}
                        className="w-full rounded-md px-2 py-2 text-left text-sm hover:bg-muted aria-[current=true]:bg-primary/10 aria-[current=true]:font-medium"
                        onClick={() => router.get('/fisio/recepcao', { q: filtros.q, paciente: p.id }, { preserveState: true })}>
                        {p.nome}
                      </button>
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="text-sm text-muted-foreground">{filtros.q.length >= 2 ? 'Nenhum paciente com esse nome.' : 'Digite o nome do paciente.'}</p>
              )}
            </Deferred>
          </CardContent>
        </Card>

        <Card>
          <CardContent className="flex flex-col gap-4 p-4">
            {paciente ? (
              <>
                <h2 className="text-base font-semibold">{paciente.nome}</h2>
                <Deferred data={['sessoes', 'declaracoes']} fallback={<Skeleton className="h-32 w-full" />}>
                  <>
                    <Emitir paciente={paciente} sessoes={sessoes ?? []} periodo={periodo} campos={campos ?? []} />
                    <div className="flex flex-col gap-2">
                      <h3 className="text-sm font-semibold">Declarações emitidas</h3>
                      {(declaracoes ?? []).length ? (
                        <ul className="flex flex-col gap-2" data-contract="fisio-recepcao-declaracoes">
                          {(declaracoes ?? []).map((d) => (
                            <li key={d.id} className="flex flex-wrap items-center gap-2 rounded-lg border border-border px-3 py-2 text-sm">
                              <span className="font-mono text-xs tabular-nums text-muted-foreground">nº {d.id} · {quando(d.emitido_em)}</span>
                              {d.profissional && <span className="text-muted-foreground">· {d.profissional}</span>}
                              <Button size="sm" variant="outline" className="ml-auto" asChild>
                                <a href={`/fisio/recepcao/documentos/${d.id}/pdf`} target="_blank" rel="noopener noreferrer"><Printer className="size-4" aria-hidden="true" /> Reimprimir</a>
                              </Button>
                              <Avisar id={d.id} />
                            </li>
                          ))}
                        </ul>
                      ) : (
                        <p className="text-sm text-muted-foreground">Nenhuma declaração emitida.</p>
                      )}
                    </div>
                  </>
                </Deferred>
              </>
            ) : (
              <p className="text-sm text-muted-foreground" data-contract="fisio-recepcao-vazio">Escolha o paciente para ver as sessões e emitir a declaração.</p>
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  );
}

RecepcaoComparecimento.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
