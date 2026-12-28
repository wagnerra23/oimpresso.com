// @memcofre
//   tela: /clinica/consultas
//   module: Clinica
//   stories: PR U2 (U2-01, U2-04, U2-06, U2-07) · UC-CLICON-01..05
//   permissao: clinica.agenda (Responsável técnico, Profissional e Recepção)
//
// Agenda da clínica: a recepção marca uma consulta em até 30 segundos (U2-04) — paciente (da lista ou
// novo, só nome e celular), quem atende, dia e hora; o resto vem preenchido. Cancelar não pergunta
// "tem certeza?": mostra "Desfazer" (princípio 5). Só agenda: nenhum dado clínico nesta tela.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { CalendarPlus, ChevronLeft, ChevronRight, Undo2, UserPlus, UserRound, X } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { PhoneInput } from '@/Components/ui/phone-input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { chamar, mensagemDeErro } from './_components/api';
import { BOTAO, CAMPO, GATILHO, diaBr, diaIso, proximoHorario } from './_components/celular';

interface Consulta { id: number; inicio: string; hora: string; duracao_min: number; situacao: 'marcada' | 'cancelada' | string; paciente_id: number; paciente: string; profissional: string | null }
interface Profissional { id: number; nome: string; profissao: string }
interface PacienteOpcao { id: number; nome: string; celular_final: string | null }
interface Props {
  dia: string;
  hoje: string;
  consultas: Consulta[];
  profissionais: Profissional[];
  pacientes: PacienteOpcao[];
  paciente_escolhido: number | null;
  paciente_aberto?: PacienteOpcao | null;
}

const A_DEFINIR = 'a-definir';
const DURACOES = [30, 50, 60, 90];

function somaDias(iso: string, n: number): string {
  const [a = 1970, m = 1, d = 1] = iso.split('-').map(Number);
  const dt = new Date(a, m - 1, d + n);
  return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
}

function MarcarConsulta({ dia, profissionais, pacientes, inicial, onMarcada, onFechar }: {
  dia: string; profissionais: Profissional[]; pacientes: PacienteOpcao[]; inicial: PacienteOpcao | null;
  onMarcada: (c: Consulta[], dia: string, texto: string) => void; onFechar: () => void;
}) {
  const [escolhido, setEscolhido] = useState<PacienteOpcao | null>(inicial);
  const [nome, setNome] = useState('');
  const [celular, setCelular] = useState('');
  const [prof, setProf] = useState<string>(profissionais.length === 1 && profissionais[0] ? String(profissionais[0].id) : A_DEFINIR);
  // Hoje depois das 23:30, a próxima meia hora já é amanhã: o dia acompanha a hora sugerida.
  const [sugestao] = useState(() => proximoHorario());
  const [data, setData] = useState(() => (dia === diaIso(new Date()) ? sugestao.dia : dia));
  const [hora, setHora] = useState(sugestao.hora);
  const [duracao, setDuracao] = useState('50');
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);

  const termo = nome.trim().toLocaleLowerCase('pt-BR');
  const daTela = termo.length < 2 ? [] : pacientes.filter((p) => p.nome.toLocaleLowerCase('pt-BR').includes(termo)).slice(0, 5);
  // A tela traz só os 200 primeiros: quem não está nela é procurado no servidor, para não nascer cadastro repetido.
  const [doServidor, setDoServidor] = useState<PacienteOpcao[]>([]);
  const procurar = termo.length >= 2 && daTela.length === 0 && pacientes.length >= 200;
  useEffect(() => {
    if (!procurar) { setDoServidor([]); return; }
    const fim = new AbortController();
    const t = window.setTimeout(() => {
      fetch(`/clinica/gestao/pacientes.json?q=${encodeURIComponent(termo)}`, { signal: fim.signal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then((r) => (r.ok ? r.json() : []))
        .then((l: { valor: string; rotulo: string }[]) => setDoServidor(l.slice(0, 5).map((x) => ({ id: Number(x.valor), nome: x.rotulo, celular_final: null }))))
        .catch(() => undefined);
    }, 300);
    return () => { window.clearTimeout(t); fim.abort(); };
  }, [termo, procurar]);
  const sugestoes = daTela.length > 0 ? daTela : doServidor;
  const novo = escolhido === null && termo.length >= 2;

  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    setEnviando(true);
    setErro(null);
    const r = await chamar<{ consultas: Consulta[]; dia: string }>('POST', '/clinica/consultas', {
      paciente_id: escolhido?.id ?? null,
      paciente_nome: escolhido ? null : nome.trim(),
      paciente_celular: escolhido ? null : celular || null,
      profissional_user_id: prof === A_DEFINIR ? null : Number(prof),
      dia: data, hora, duracao_min: Number(duracao),
    });
    setEnviando(false);
    if (!r.ok) return setErro(mensagemDeErro(r.json));
    onMarcada(r.json.consultas, r.json.dia, `Consulta marcada: ${diaBr(data)}, ${hora}, ${escolhido?.nome ?? nome.trim()}.`);
  };

  return (
    <section aria-labelledby="h-marcar" data-contract="marcar-consulta" className="rounded-lg border border-primary/40 bg-card p-4">
      <div className="flex items-center justify-between gap-2">
        <h2 id="h-marcar" className="text-lg font-semibold">Marcar consulta</h2>
        <Button type="button" variant="ghost" className={BOTAO} onClick={onFechar} aria-label="Fechar sem marcar"><X className="size-4" aria-hidden="true" /></Button>
      </div>
      <form onSubmit={enviar} className="mt-2 flex flex-col gap-4" noValidate>
        <div>
          <Label variant="shadcn" htmlFor="consulta-paciente" className="text-base">Paciente</Label>
          {escolhido ? (
            <div className="mt-1 flex min-h-11 items-center justify-between gap-2 rounded-md border border-border px-3" data-contract="paciente-escolhido">
              <span className="flex items-center gap-2 font-medium"><UserRound className="size-4" aria-hidden="true" /> {escolhido.nome}</span>
              <Button type="button" variant="ghost" className={BOTAO} onClick={() => { setEscolhido(null); setNome(''); }}>Trocar</Button>
            </div>
          ) : (
            <>
              <Input id="consulta-paciente" variant="shadcn" className={`mt-1 ${CAMPO}`} value={nome} autoComplete="off"
                onChange={(e) => setNome(e.target.value)} placeholder="Digite o nome" aria-describedby="consulta-paciente-dica" />
              {sugestoes.length > 0 && (
                <ul aria-label="Pacientes encontrados" className="mt-1 flex flex-col rounded-md border border-border">
                  {sugestoes.map((p) => (
                    <li key={p.id}>
                      <button type="button" className="flex min-h-11 w-full items-center gap-2 px-3 text-left text-base hover:bg-muted"
                        onClick={() => setEscolhido(p)}>
                        <UserRound className="size-4 text-muted-foreground" aria-hidden="true" /> {p.nome}
                        {p.celular_final && <span className="text-muted-foreground">· final {p.celular_final}</span>}
                      </button>
                    </li>
                  ))}
                </ul>
              )}
              <p id="consulta-paciente-dica" className="mt-1 text-muted-foreground">
                {!novo && 'Escolha na lista ou escreva o nome de um paciente novo.'}
                {novo && sugestoes.length > 0 && 'Toque no paciente da lista. Se for outra pessoa, siga: ela entra na clínica como paciente novo.'}
                {novo && sugestoes.length === 0 && <span className="flex items-center gap-1"><UserPlus className="size-4" aria-hidden="true" /> Paciente novo: “{nome.trim()}” entra na clínica ao marcar.</span>}
              </p>
            </>
          )}
        </div>

        {novo && (
          <div>
            <Label variant="shadcn" htmlFor="consulta-celular" className="text-base">Celular do paciente (opcional)</Label>
            <PhoneInput id="consulta-celular" variant="shadcn" className={`mt-1 ${CAMPO}`} value={celular} onValueChange={({ digits }) => setCelular(digits)} />
          </div>
        )}

        <div>
          <Label variant="shadcn" htmlFor="consulta-profissional" className="text-base">Quem atende</Label>
          <Select value={prof} onValueChange={setProf}>
            <SelectTrigger id="consulta-profissional" variant="shadcn" className={`mt-1 ${GATILHO}`}><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value={A_DEFINIR} className="min-h-11 text-base">A definir</SelectItem>
              {profissionais.map((p) => (
                <SelectItem key={p.id} value={String(p.id)} className="min-h-11 text-base">{p.nome} · {p.profissao}</SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>

        <div className="grid grid-cols-2 gap-3">
          <div>
            <Label variant="shadcn" htmlFor="consulta-dia" className="text-base">Dia</Label>
            <Input id="consulta-dia" type="date" variant="shadcn" className={`mt-1 ${CAMPO}`} value={data} onChange={(e) => setData(e.target.value)} />
          </div>
          <div>
            <Label variant="shadcn" htmlFor="consulta-hora" className="text-base">Hora</Label>
            <Input id="consulta-hora" type="time" step={300} variant="shadcn" className={`mt-1 ${CAMPO}`} value={hora} onChange={(e) => setHora(e.target.value)} />
          </div>
        </div>

        <div>
          <Label variant="shadcn" htmlFor="consulta-duracao" className="text-base">Duração</Label>
          <Select value={duracao} onValueChange={setDuracao}>
            <SelectTrigger id="consulta-duracao" variant="shadcn" className={`mt-1 ${GATILHO}`}><SelectValue /></SelectTrigger>
            <SelectContent>
              {DURACOES.map((d) => <SelectItem key={d} value={String(d)} className="min-h-11 text-base">{d} minutos</SelectItem>)}
            </SelectContent>
          </Select>
        </div>

        {erro && <p role="alert" className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-destructive">{erro}</p>}
        <Button type="submit" className={BOTAO} disabled={enviando}>{enviando ? 'Marcando…' : 'Marcar consulta'}</Button>
      </form>
    </section>
  );
}

export default function ClinicaConsultas({ dia: diaInicial, hoje, consultas: iniciais, profissionais, pacientes, paciente_escolhido, paciente_aberto }: Props) {
  const parametros = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : new URLSearchParams();
  const [dia, setDia] = useState(diaInicial);
  const [consultas, setConsultas] = useState(iniciais);
  const [aberto, setAberto] = useState(parametros.has('novo') || paciente_escolhido !== null);
  const [aviso, setAviso] = useState<{ texto: string; desfazer?: number } | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const inicial = pacientes.find((p) => p.id === paciente_escolhido) ?? paciente_aberto ?? null;

  const irPara = (novoDia: string) => router.get('/clinica/consultas', { dia: novoDia }, { preserveScroll: true });
  const cancelar = async (c: Consulta) => {
    const r = await chamar<{ consultas: Consulta[] }>('POST', `/clinica/consultas/${c.id}/cancelar`);
    if (!r.ok) return setErro(mensagemDeErro(r.json));
    setConsultas(r.json.consultas);
    setAviso({ texto: `Consulta de ${c.paciente} às ${c.hora} cancelada.`, desfazer: c.id });
  };
  const desfazer = async (id: number) => {
    const r = await chamar<{ consultas: Consulta[] }>('POST', `/clinica/consultas/${id}/desfazer`);
    if (!r.ok) return setErro(mensagemDeErro(r.json));
    setConsultas(r.json.consultas);
    setAviso({ texto: 'Pronto: a consulta voltou para a agenda.' });
  };
  const marcadas = consultas.filter((c) => c.situacao === 'marcada');

  return (
    <div data-screen-label="Clínica · Agenda">
      <PageHeader
        title="Agenda"
        actions={!aberto ? <><Button variant="outline" className={BOTAO} asChild><Link href="/clinica/gestao/dia">Atender o dia</Link></Button><Button className={BOTAO} onClick={() => { setAberto(true); setAviso(null); }}><CalendarPlus className="size-4" aria-hidden="true" /> Marcar consulta</Button></> : undefined}
      />
      <Stack gap={4} className="mx-auto w-full max-w-2xl p-4 text-base" data-u2-corpo="">
        {aviso && (
          <div role="status" className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-muted p-3" data-contract="aviso-agenda">
            <span>{aviso.texto}</span>
            {aviso.desfazer !== undefined && (
              <Button variant="outline" className={BOTAO} onClick={() => desfazer(aviso.desfazer as number)}><Undo2 className="size-4" aria-hidden="true" /> Desfazer</Button>
            )}
          </div>
        )}
        {erro && <p role="alert" className="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-destructive">{erro}</p>}

        {aberto && (
          <MarcarConsulta
            dia={dia}
            profissionais={profissionais}
            pacientes={pacientes}
            inicial={inicial}
            onFechar={() => setAberto(false)}
            onMarcada={(lista, diaMarcado, texto) => {
              setConsultas(lista);
              setDia(diaMarcado);
              setAberto(false);
              setAviso({ texto });
              if (diaMarcado !== dia) router.get('/clinica/consultas', { dia: diaMarcado }, { preserveScroll: true, preserveState: true, only: ['dia', 'consultas'] });
            }}
          />
        )}

        <nav aria-label="Escolher o dia" className="flex items-center justify-between gap-2">
          <Button variant="outline" className={BOTAO} onClick={() => irPara(somaDias(dia, -1))} aria-label="Dia anterior"><ChevronLeft className="size-4" aria-hidden="true" /></Button>
          <h2 className="min-w-0 flex-1 text-center text-lg font-semibold first-letter:uppercase" aria-live="polite">{dia === hoje ? `Hoje, ${diaBr(dia)}` : diaBr(dia)}</h2>
          <div className="flex gap-2">
            {dia !== hoje && <Button variant="outline" className={BOTAO} onClick={() => irPara(hoje)}>Hoje</Button>}
            <Button variant="outline" className={BOTAO} onClick={() => irPara(somaDias(dia, 1))} aria-label="Próximo dia"><ChevronRight className="size-4" aria-hidden="true" /></Button>
          </div>
        </nav>

        {marcadas.length === 0 ? (
          <div className="rounded-lg border border-dashed border-border p-4" data-contract="agenda-vazia">
            <p className="font-medium">Nenhuma consulta neste dia.</p>
            <p className="text-muted-foreground">Quando um paciente ligar, use “Marcar consulta”: leva menos de meio minuto.</p>
            {!aberto && <Button className={`mt-3 ${BOTAO}`} onClick={() => setAberto(true)}><CalendarPlus className="size-4" aria-hidden="true" /> Marcar consulta</Button>}
          </div>
        ) : (
          <ul aria-label="Consultas do dia" className="flex flex-col divide-y divide-border rounded-lg border border-border">
            {marcadas.map((c) => (
              <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2" data-consulta={c.id}>
                <div className="flex items-center gap-3">
                  <span className="w-14 font-mono text-lg font-semibold tabular-nums">{c.hora}</span>
                  <div>
                    <p className="font-medium">{c.paciente}</p>
                    <p className="text-muted-foreground">{c.profissional ?? 'Quem atende: a definir'} · {c.duracao_min} min</p>
                  </div>
                </div>
                <Button variant="ghost" className={BOTAO} onClick={() => cancelar(c)} aria-label={`Cancelar a consulta de ${c.paciente} às ${c.hora}`}>Cancelar</Button>
              </li>
            ))}
          </ul>
        )}
        <p className="text-muted-foreground">
          O paciente marcar sozinho pelo celular e o lembrete por WhatsApp chegam com o plano de gestão. <Link href="/clinica/agenda" className="inline-flex min-h-11 items-center text-primary underline underline-offset-4">Saber mais</Link>
        </p>
      </Stack>
    </div>
  );
}

ClinicaConsultas.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
