// @memcofre
//   tela: /terapia-ocupacional/planos/{id}
//   module: TerapiaOcupacional
//   stories: US-TO-001, US-TO-002, US-TO-003 (UC-TOP-01..07)
//   permissao: terapiaocupacional.access + TO ativa na equipe do plano · escrever e aplicar exigem perfil CREFITO completo
//
// Prontuário de TO (PT-03 · Res. COFFITO 415/2012 · ADR 0461 D4): perfil ocupacional, diagnóstico e prognóstico
// terapêutico-ocupacional e evolução, assinados e sem exclusão — corrigir é retificar. Instrumentos funcionais
// (WHODAS 2.0, Barthel, Lawton) pontuados no servidor, com gráfico por data, e a prévia da seção funcional do
// laudo conjunto com os códigos CIF. Layout só por primitivos (Stack/Inline/Grid — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Pencil, Plus, ShieldCheck } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import Chart from '@/Components/shared/Chart';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import EmptyState from '@/Components/shared/EmptyState';
import { DossieCartao, DossieFaixa, DossieQuemVe, DossieTrilha, type EtapaDossie } from '@/Components/shared/Dossie';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import {
  DOMINIOS_WHODAS,
  ROTULO_INSTRUMENTO,
  VARIANTE_REGISTRO_TO,
  dataBR,
  inteiro,
  pct,
  quandoBR,
  type AplicacaoTo,
  type Instrumento,
  type PerfilCrefito,
  type PlanoTo,
  type RegistroTo,
  type SecaoFuncional,
  type TipoRegistro,
} from './_components/tipos';
import { ROTULO_MODALIDADE, type PainelPacing, type TermoTelessaude } from './_components/pacing';
import { CartaoPacing, CartaoTermo } from './_components/TelessaudePacing';
import { hojeLocal } from '@/Lib/datetime-br';

interface Props {
  plano: PlanoTo;
  perfil: PerfilCrefito;
  tipos: TipoRegistro[];
  registros: RegistroTo[];
  instrumentos: Instrumento[];
  aplicacoes: AplicacaoTo[];
  secao: SecaoFuncional | null;
  modalidades: { modalidade: string; rotulo: string }[];
  termo: TermoTelessaude | null;
  pacing: PainelPacing;
}

// Cartão do canvas premium do Fisio (EvolucaoPaciente): rótulo 12px/600 caixa-alta, borda e raio do DS.
const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function Campo({ id, rotulo, erro, children }: { id: string; rotulo: string; erro?: string; children: ReactNode }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      {children}
      <Erro msg={erro} />
    </Stack>
  );
}

function Gaveta({ titulo, descricao, onClose, children }: { titulo: string; descricao: string; onClose: () => void; children: ReactNode }) {
  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{titulo}</SheetTitle>
          <SheetDescription>{descricao}</SheetDescription>
        </SheetHeader>
        {children}
      </SheetContent>
    </Sheet>
  );
}

function Cabecalho({ titulo, id, children }: { titulo: string; id: string; children?: ReactNode }) {
  return (
    <Inline gap={2} align="center" justify="between">
      <h2 id={id} className={ROTULO}>{titulo}</h2>
      {children}
    </Inline>
  );
}

function NovoRegistro({ plano, tipos, modalidades, retifica, onClose }: { plano: PlanoTo; tipos: TipoRegistro[]; modalidades: Props['modalidades']; retifica: RegistroTo | null; onClose: () => void }) {
  const form = useForm({ tipo: retifica?.tipo ?? '', texto: '', modalidade: 'presencial', retifica_id: retifica ? String(retifica.id) : '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/terapia-ocupacional/planos/${plano.id}/registros`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Gaveta
      titulo={retifica ? 'Retificar registro' : 'Novo registro no prontuário'}
      descricao={
        retifica
          ? `O registro de ${quandoBR(retifica.em)} continua no prontuário; a retificação aponta para ele.`
          : 'O registro sai assinado com o seu CREFITO e fica guardado por 5 anos, sem exclusão (Res. COFFITO 415/2012).'
      }
      onClose={onClose}
    >
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="to-tipo" rotulo="Parte do prontuário" erro={form.errors.tipo}>
            <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)} disabled={retifica !== null}>
              <SelectTrigger id="to-tipo"><SelectValue placeholder="Escolha a parte" /></SelectTrigger>
              <SelectContent>
                {tipos.map((t) => <SelectItem key={t.tipo} value={t.tipo}>{t.rotulo}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Campo id="to-modalidade" rotulo="Modalidade do atendimento" erro={form.errors.modalidade}>
            <Select value={form.data.modalidade} onValueChange={(v) => form.setData('modalidade', v)}>
              <SelectTrigger id="to-modalidade"><SelectValue /></SelectTrigger>
              <SelectContent>
                {modalidades.map((m) => <SelectItem key={m.modalidade} value={m.modalidade}>{m.rotulo}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Campo id="to-texto" rotulo="Registro" erro={form.errors.texto ?? form.errors.retifica_id}>
            <Textarea id="to-texto" rows={10} value={form.data.texto} onChange={(e) => form.setData('texto', e.target.value)} />
          </Campo>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || form.data.tipo === ''}>{retifica ? 'Assinar retificação' : 'Assinar e incluir'}</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}

interface FormAplicacao {
  instrumento: string;
  aplicado_em: string;
  momento: string;
  trabalha: boolean;
  respostas: Record<string, string>;
}

function AplicarInstrumento({ plano, instrumentos, onClose }: { plano: PlanoTo; instrumentos: Instrumento[]; onClose: () => void }) {
  const form = useForm<FormAplicacao>({
    instrumento: instrumentos[0]?.codigo ?? '',
    aplicado_em: hojeLocal(),
    momento: '',
    trabalha: false,
    respostas: {},
  });
  const erros = form.errors as Record<string, string | undefined>;
  const atual = instrumentos.find((i) => i.codigo === form.data.instrumento);
  const itens = (atual?.itens ?? []).filter((i) => !i.so_quem_trabalha || form.data.trabalha);
  const completo = itens.length > 0 && itens.every((i) => (form.data.respostas[i.codigo] ?? '') !== '');
  const trocar = (codigo: string) => form.setData((d) => ({ ...d, instrumento: codigo, respostas: {} }));
  const responder = (codigo: string, v: string) => form.setData('respostas', { ...form.data.respostas, [codigo]: v });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      ...d,
      trabalha: d.instrumento === 'whodas36' ? d.trabalha : null,
      respostas: Object.fromEntries(itens.map((i) => [i.codigo, Number(d.respostas[i.codigo])])),
    }));
    form.post(`/terapia-ocupacional/planos/${plano.id}/instrumentos`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Gaveta
      titulo="Aplicar instrumento"
      descricao="Transcreva as respostas do formulário impresso da versão brasileira validada, item por item, pelo código. O escore é calculado no servidor."
      onClose={onClose}
    >
      <Stack gap={4} className="px-4 pb-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="to-inst" rotulo="Instrumento" erro={erros.instrumento}>
            <Select value={form.data.instrumento} onValueChange={trocar}>
              <SelectTrigger id="to-inst"><SelectValue placeholder="Escolha o instrumento" /></SelectTrigger>
              <SelectContent>
                {instrumentos.map((i) => <SelectItem key={i.codigo} value={i.codigo}>{i.rotulo}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Grid gap={3} className="grid-cols-2">
            <Campo id="to-data" rotulo="Data da aplicação" erro={erros.aplicado_em}>
              <Input id="to-data" type="date" value={form.data.aplicado_em} onChange={(e) => form.setData('aplicado_em', e.target.value)} />
            </Campo>
            <Campo id="to-momento" rotulo="Momento (opcional)" erro={erros.momento}>
              <Input id="to-momento" placeholder="basal, 3 meses…" value={form.data.momento} onChange={(e) => form.setData('momento', e.target.value)} />
            </Campo>
          </Grid>
          {form.data.instrumento === 'whodas36' && (
            <Stack gap={1}>
              <Inline gap={2} align="center">
                <Checkbox id="to-trabalha" checked={form.data.trabalha} onCheckedChange={(v) => form.setData('trabalha', v === true)} />
                <Label htmlFor="to-trabalha">Trabalha ou estuda (responde D5.5 a D5.8)</Label>
              </Inline>
              <Erro msg={erros.trabalha} />
            </Stack>
          )}
          <Erro msg={erros.respostas} />
          <Grid gap={3} className="grid-cols-2" role="group" aria-label="Respostas por item">
            {itens.map((i) => (
              <Campo key={i.codigo} id={`to-item-${i.codigo}`} rotulo={`${i.rotulo} · ${i.cif}`} erro={erros[`respostas.${i.codigo}`]}>
                <Select value={form.data.respostas[i.codigo] ?? ''} onValueChange={(v) => responder(i.codigo, v)}>
                  <SelectTrigger id={`to-item-${i.codigo}`}><SelectValue placeholder="—" /></SelectTrigger>
                  <SelectContent>
                    {i.valores.map((v) => <SelectItem key={v} value={String(v)}>{v}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Campo>
            ))}
          </Grid>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || !completo}>Registrar aplicação</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}
function GraficoInstrumento({ codigo, aplicacoes }: { codigo: string; aplicacoes: AplicacaoTo[] }) {
  const whodas = codigo.startsWith('whodas');
  const nome = ROTULO_INSTRUMENTO[codigo] ?? codigo;
  const ultima = aplicacoes[aplicacoes.length - 1];
  const dominios = ultima ? Object.entries(ultima.detalhe) : [];

  return (
    <Stack gap={3} className="rounded-md border border-border p-3" data-contract={`to-grafico-${codigo}`}>
      <Inline gap={2} align="center" justify="between" wrap>
        <span className="text-sm font-medium">{nome}</span>
        <span className="text-xs text-muted-foreground">{whodas ? 'maior = mais dificuldade' : 'maior = mais independência'}</span>
      </Inline>
      <figure aria-label={`Evolução do ${nome} por data`}>
        <Chart
          type="line"
          height={140}
          data={aplicacoes.map((a) => ({ label: a.momento ? `${dataBR(a.aplicado_em)} · ${a.momento}` : dataBR(a.aplicado_em), value: whodas ? a.percentual : a.escore }))}
          formatValue={(v) => (whodas ? pct(v) : inteiro(v))}
        />
        <figcaption className="text-xs text-muted-foreground">
          {whodas ? 'Percentual da faixa da soma simples (0 = nenhuma dificuldade, 100 = extrema); não é o escore complexo da OMS.' : 'Soma dos itens por data de aplicação.'}
        </figcaption>
      </figure>
      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <caption className="sr-only">Aplicações do {nome}</caption>
          <thead>
            <tr className="text-left text-xs text-muted-foreground">
              <th scope="col" className="py-1 font-medium">Data</th>
              <th scope="col" className="py-1 font-medium">Momento</th>
              <th scope="col" className="py-1 text-right font-medium">Escore</th>
              <th scope="col" className="py-1 text-right font-medium">Faixa</th>
              {whodas && <th scope="col" className="py-1 text-right font-medium">%</th>}
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {[...aplicacoes].reverse().map((a) => (
              <tr key={a.id}>
                <td className="py-1.5 font-mono tabular-nums">{dataBR(a.aplicado_em)}</td>
                <td className="py-1.5">{a.momento ?? '—'}</td>
                <td className="py-1.5 text-right font-mono tabular-nums">{inteiro(a.escore)}</td>
                <td className="py-1.5 text-right font-mono tabular-nums text-muted-foreground">{inteiro(a.minimo)} a {inteiro(a.maximo)}</td>
                {whodas && <td className="py-1.5 text-right font-mono tabular-nums">{pct(a.percentual)}</td>}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {whodas && dominios.length > 0 && (
        <Inline gap={2} wrap aria-label="Domínios na última aplicação">
          {dominios.map(([d, v]) => (
            <Badge key={d} variant="neutral">
              {d} {DOMINIOS_WHODAS[d] ?? ''} · <span className="font-mono tabular-nums">{pct(v.percentual)}</span>
            </Badge>
          ))}
        </Inline>
      )}
    </Stack>
  );
}

function SecaoLaudo({ secao }: { secao: SecaoFuncional | null }) {
  return (
    <Stack gap={3} className={CARTAO} data-contract="to-secao-laudo" aria-labelledby="to-laudo-titulo" asChild>
      <section>
        <Cabecalho titulo="Seção funcional do laudo conjunto" id="to-laudo-titulo" />
        {secao === null ? (
          <EmptyState icon="clipboard-list" title="Nada para o laudo ainda" description="Aplique o WHODAS, o Barthel ou o Lawton: cada item entra na seção funcional com o seu código CIF e a série por data." />
        ) : (
          <>
            <p className="text-xs text-muted-foreground">{secao.aviso}</p>
            <Grid gap={3} className="md:grid-cols-3">
              {secao.dominios.map((d) => (
                <Stack key={d.dominio} gap={2} className="rounded-md border border-border p-3" data-contract={`to-dominio-${d.dominio}`}>
                  <span className="text-sm font-medium">{d.rotulo}</span>
                  {d.serie.length === 0 ? (
                    <p className="text-xs text-muted-foreground">Sem aplicação que cubra este domínio.</p>
                  ) : (
                    <Stack gap={1} asChild>
                      <ol>
                        {d.serie.map((p) => (
                          <li key={`${p.aplicacao_id}-${p.recorte}`} className="text-xs">
                            <span className="font-mono tabular-nums">{dataBR(p.data)}</span> · {ROTULO_INSTRUMENTO[p.instrumento] ?? p.instrumento}
                            {p.recorte !== 'total' ? ` ${p.recorte}` : ''}:{' '}
                            <span className="font-mono tabular-nums">{inteiro(p.soma)} ({inteiro(p.minimo)} a {inteiro(p.maximo)})</span>
                          </li>
                        ))}
                      </ol>
                    </Stack>
                  )}
                  {d.cif.length > 0 && (
                    <Inline gap={1} wrap aria-label={`Códigos CIF de ${d.rotulo}`}>
                      {d.cif.map((c) => (
                        <Badge key={c.codigo} variant="info" title={`${c.titulo} — ${c.itens.join(', ')}`}>
                          <span className="font-mono">{c.codigo}</span>
                        </Badge>
                      ))}
                    </Inline>
                  )}
                </Stack>
              ))}
            </Grid>
          </>
        )}
      </section>
    </Stack>
  );
}
function ListaRegistros({ registros, rotulo, podeEscrever, onRetificar }: { registros: RegistroTo[]; rotulo: (t: string) => string; podeEscrever: boolean; onRetificar: (r: RegistroTo) => void }) {
  const quandoOriginal = (id: number) => {
    const o = registros.find((r) => r.id === id);
    return o ? quandoBR(o.em) : 'data anterior';
  };

  return (
    <Stack gap={0} divider asChild>
      <ol>
        {registros.map((r) => (
          <Stack key={r.id} gap={1} className="py-3" asChild>
            <li>
              <Inline gap={2} align="center" justify="between" wrap>
                <Inline gap={2} align="center" wrap>
                  <Badge variant={VARIANTE_REGISTRO_TO[r.tipo] ?? 'neutral'}>{rotulo(r.tipo)}</Badge>
                  {r.retifica_id !== null && <Badge variant="warning">retificação</Badge>}
                  {r.modalidade && r.modalidade !== 'presencial' && <Badge variant="info">{ROTULO_MODALIDADE[r.modalidade] ?? r.modalidade}</Badge>}
                  <span className="text-xs text-muted-foreground">
                    {r.autor} · <span className="font-mono tabular-nums">{r.crefito}</span> · {quandoBR(r.em)}
                  </span>
                </Inline>
                {podeEscrever && (
                  <Button size="sm" variant="ghost" onClick={() => onRetificar(r)}>
                    <Pencil className="size-4" aria-hidden="true" /> Retificar
                  </Button>
                )}
              </Inline>
              {r.retifica_id !== null && <p className="text-xs text-muted-foreground">Retifica o registro de {quandoOriginal(r.retifica_id)}.</p>}
              <p className="whitespace-pre-wrap text-sm">{r.texto}</p>
              <Inline gap={1} align="center" className="text-xs text-muted-foreground">
                <ShieldCheck className="size-3.5" aria-hidden="true" />
                <span>
                  {r.assinatura_confere ? 'Assinado' : 'Assinatura não confere'} · <span className="font-mono">{r.assinatura}</span> · guarda até {dataBR(r.guardar_ate)}
                </span>
              </Inline>
            </li>
          </Stack>
        ))}
      </ol>
    </Stack>
  );
}

export default function ProntuarioTo({ plano, perfil, tipos, registros, instrumentos, aplicacoes, secao, modalidades, termo, pacing }: Props) {
  const [aberto, setAberto] = useState<'registro' | 'instrumento' | null>(null);
  const [retifica, setRetifica] = useState<RegistroTo | null>(null);
  const [filtro, setFiltro] = useState<string>('todos');
  const rotulo = (tipo: string) => tipos.find((t) => t.tipo === tipo)?.rotulo ?? tipo;
  const visiveis = filtro === 'todos' ? registros : registros.filter((r) => r.tipo === filtro);
  const porInstrumento = ['whodas12', 'whodas36', 'barthel', 'lawton']
    .map((c) => [c, aplicacoes.filter((a) => a.instrumento === c)] as const)
    .filter(([, lista]) => lista.length > 0);
  const ultimo = (pred: (a: AplicacaoTo) => boolean) => [...aplicacoes].reverse().find(pred);
  const whodas = ultimo((a) => a.instrumento.startsWith('whodas'));
  const barthel = ultimo((a) => a.instrumento === 'barthel');
  const lawton = ultimo((a) => a.instrumento === 'lawton');
  const fechar = () => {
    setAberto(null);
    setRetifica(null);
  };
  // Etapas do acompanhamento de TO (perfil `to` do protótipo saude/Dossie.dc.html), derivadas só dos registros,
  // das aplicações e da prévia da seção funcional que a tela já recebe.
  const passos = [
    { titulo: 'Perfil ocupacional', feito: registros.some((r) => r.tipo === 'perfil_ocupacional') },
    { titulo: 'Instrumentos de base', feito: aplicacoes.length > 0 },
    { titulo: 'Intervenção', feito: registros.some((r) => r.tipo === 'evolucao') },
    { titulo: 'Parte no laudo', feito: secao !== null },
    { titulo: 'Reavaliação', feito: porInstrumento.some(([, lista]) => lista.length > 1) },
  ];
  const proxima = passos.findIndex((p) => !p.feito);
  const etapas = passos.map((p, i): EtapaDossie => ({ titulo: p.titulo, estado: p.feito ? 'feito' : i === proxima ? 'agora' : 'depois' }));

  return (
    <div data-screen-label="Prontuário de terapia ocupacional">
      <PageHeader
        title={plano.paciente}
        subtitle={`Terapia ocupacional · ${plano.linha} · basal em ${dataBR(plano.inicio)}`}
        actions={
          <Inline gap={2} align="center">
            <DossieQuemVe texto="Prontuário de TO · terapeutas da equipe" />
            <Button variant="outline" asChild><Link href="/terapia-ocupacional"><ArrowLeft className="size-4" aria-hidden="true" /> Pacientes</Link></Button>
            {perfil.pode_escrever && (
              <>
                {instrumentos.length > 0 && (
                  <Button variant="outline" onClick={() => setAberto('instrumento')}><Plus className="size-4" aria-hidden="true" /> Instrumento</Button>
                )}
                <Button onClick={() => setAberto('registro')}><Plus className="size-4" aria-hidden="true" /> Registro</Button>
              </>
            )}
          </Inline>
        }
      />
      <Grid gap={4} className="p-4 lg:grid-cols-[1fr_320px]">
        <Stack gap={4} data-contract="detalhe">
          <KpiGrid cols={4}>
            <KpiCard label="WHODAS (último)" value={pct(whodas?.percentual)} icon="activity" description={whodas ? `em ${dataBR(whodas.aplicado_em)}` : 'sem aplicação'} />
            <KpiCard label="Barthel" value={barthel ? `${inteiro(barthel.escore)}/100` : '—'} icon="hand" description={barthel ? `em ${dataBR(barthel.aplicado_em)}` : undefined} />
            <KpiCard label="Lawton" value={lawton ? `${inteiro(lawton.escore)}/8` : '—'} icon="briefcase" description={lawton ? `em ${dataBR(lawton.aplicado_em)}` : undefined} />
            <KpiCard label="Registros" value={registros.length} icon="file-text" />
          </KpiGrid>

          <DossieFaixa titulo="O dia a dia do paciente:">
            como a fibromialgia pesa no trabalho, na casa e no autocuidado, medido por instrumentos padronizados. O WHODAS entra no laudo conjunto do Serviço social.
          </DossieFaixa>

          <DossieTrilha
            titulo="Acompanhamento de TO"
            meta={proxima === -1 ? 'todas as etapas feitas' : `etapa ${proxima + 1} de ${etapas.length} · próximo passo: ${etapas[proxima]?.titulo.toLowerCase() ?? ''}`}
            etapas={etapas}
          />

          <Stack gap={3} className={CARTAO} data-contract="to-instrumentos" aria-labelledby="to-inst-titulo" asChild>
            <section>
              <Cabecalho titulo="Instrumentos funcionais" id="to-inst-titulo" />
              {porInstrumento.length === 0 ? (
                <EmptyState icon="activity" title="Nenhuma aplicação ainda" description="Aplique o WHODAS 2.0 no basal e repita nos próximos momentos: o gráfico mostra a evolução por data." />
              ) : (
                <Grid gap={3} className="xl:grid-cols-2">
                  {porInstrumento.map(([codigo, lista]) => <GraficoInstrumento key={codigo} codigo={codigo} aplicacoes={lista} />)}
                </Grid>
              )}
            </section>
          </Stack>

          <SecaoLaudo secao={secao} />

          <CartaoTermo planoId={plano.id} termo={termo} podeEscrever={perfil.pode_escrever} />

          <CartaoPacing planoId={plano.id} pacing={pacing} podeEscrever={perfil.pode_escrever} />

          <Stack gap={3} className={CARTAO} data-contract="to-prontuario" aria-labelledby="to-pront-titulo" asChild>
            <section>
              <Cabecalho titulo="Prontuário" id="to-pront-titulo">
                <Select value={filtro} onValueChange={setFiltro}>
                  <SelectTrigger aria-label="Filtrar por parte do prontuário" className="w-64"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="todos">Todas as partes</SelectItem>
                    {tipos.map((t) => <SelectItem key={t.tipo} value={t.tipo}>{t.rotulo}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Cabecalho>
              {visiveis.length === 0 ? (
                <EmptyState icon="file-text" title="Nenhum registro ainda" description="Comece pelo perfil ocupacional; depois o diagnóstico, o prognóstico e as evoluções." />
              ) : (
                <ListaRegistros registros={visiveis} rotulo={rotulo} podeEscrever={perfil.pode_escrever} onRetificar={(r) => { setRetifica(r); setAberto('registro'); }} />
              )}
            </section>
          </Stack>
        </Stack>

        <Stack gap={4}>
          <Stack gap={2} className={CARTAO} data-contract="to-perfil" aria-labelledby="to-perfil-titulo" asChild>
            <section>
              <h2 id="to-perfil-titulo" className={ROTULO}>Seu perfil no conselho</h2>
              {perfil.pode_escrever ? (
                <p className="font-mono text-sm tabular-nums">{perfil.conselho} {perfil.registro}/{perfil.uf}</p>
              ) : (
                <p className="text-sm text-muted-foreground">
                  Seu número de CREFITO e a UF não estão na equipe deste plano. Você lê o prontuário, mas só escreve e aplica instrumentos depois que o
                  coordenador do caso completar seu registro na Linha de cuidado.
                </p>
              )}
            </section>
          </Stack>
          <Stack gap={2} className={CARTAO} aria-labelledby="to-sigilo-titulo" asChild>
            <section>
              <h2 id="to-sigilo-titulo" className={ROTULO}>Sigilo</h2>
              <p className="text-sm text-muted-foreground">
                Só as terapeutas ocupacionais da equipe deste plano veem este prontuário. Para o laudo conjunto sai só a evidência funcional dos
                instrumentos, com os códigos CIF.
              </p>
            </section>
          </Stack>
          <DossieCartao
            id="to-regras"
            titulo="O que este dossiê guarda"
            meta="regras"
            linhas={[
              { titulo: 'Registros', sub: 'Perfil, diagnóstico, prognóstico e evolução; corrigir cria uma retificação', selo: 'COFFITO 415/2012', variante: 'neutral' },
              { titulo: 'Instrumentos', sub: 'WHODAS 2.0, Barthel e Lawton pontuados no servidor', selo: `${aplicacoes.length} ${aplicacoes.length === 1 ? 'aplicação' : 'aplicações'}`, variante: 'neutral' },
              { titulo: 'Assinatura', sub: 'Cada registro leva o CREFITO de quem escreveu', selo: 'CREFITO', variante: 'success' },
            ]}
          />
        </Stack>
      </Grid>
      {aberto === 'registro' && <NovoRegistro plano={plano} tipos={tipos} modalidades={modalidades} retifica={retifica} onClose={fechar} />}
      {aberto === 'instrumento' && <AplicarInstrumento plano={plano} instrumentos={instrumentos} onClose={fechar} />}
    </div>
  );
}

ProntuarioTo.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;