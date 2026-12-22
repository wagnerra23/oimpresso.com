// @memcofre
//   tela: /nutricao/planos/{id}
//   module: Nutricao
//   stories: US-NUT-001, US-NUT-002, US-NUT-003, US-NUT-005, US-NUT-006 (UC-NUTP-01..05, UC-NUTP-08, UC-NUTP-09)
//   permissao: nutricao.access + nutricionista ativo na equipe do plano · escrever exige perfil CRN completo
//
// Prontuário nutricional (PT-03 · Res. CFN 594/2017 · ADR 0461 D4): anamnese, diagnóstico
// nutricional, conduta e evolução, sem exclusão — corrigir é retificar. Antropometria por data com
// gráfico do peso; o IMC é calculado no servidor. Layout só por primitivos (Stack/Inline/Grid — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, FileSignature, Pencil, Plus } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import Chart from '@/Components/shared/Chart';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import EmptyState from '@/Components/shared/EmptyState';
import { DossieCartao, DossieFaixa, DossieQuemVe, DossieTrilha, type EtapaDossie } from '@/Components/shared/Dossie';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import {
  FAIXAS_IMC,
  VARIANTE_IMC,
  VARIANTE_TIPO,
  dataBR,
  decimal1,
  quandoBR,
  type Medida,
  type PerfilCrn,
  type PlanoNutricao,
  type RegistroProntuario,
  type TipoRegistro,
} from './_components/tipos';
import { PlanoAlimentarNutricao, type PlanoAlimentarVigente, type Recordatorio } from './_components/PlanoAlimentar';
import { TelenutricaoNutricao, type PrescricaoSuplemento, type TermoTelenutricao } from './_components/Telenutricao';
import { hojeLocal } from '@/Lib/datetime-br';

interface Props {
  plano: PlanoNutricao;
  perfil: PerfilCrn;
  tipos: TipoRegistro[];
  registros: RegistroProntuario[];
  medidas: Medida[];
  recordatorios: Recordatorio[];
  plano_alimentar: PlanoAlimentarVigente | null;
  taco_liberada: boolean;
  termo_telenutricao: TermoTelenutricao;
  suplementos: PrescricaoSuplemento[];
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

/** Lê o .p7s do assinador como base64 (o servidor confere o CMS com o documento exato). */
function lerBase64(arquivo: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const leitor = new FileReader();
    leitor.onload = () => resolve(String(leitor.result).replace(/^data:[^,]*,/, ''));
    leitor.onerror = () => reject(leitor.error);
    leitor.readAsDataURL(arquivo);
  });
}

// Assinatura ICP-Brasil do registro (ADR 0472 · US-LC-018 · Res. CFM 1.821): baixa o documento
// exato, assina no assinador A1/A3 e envia o .p7s. Alterar o registro depois invalida a assinatura.
function AssinarRegistro({ plano, registro, onClose }: { plano: PlanoNutricao; registro: RegistroProntuario; onClose: () => void }) {
  const form = useForm({ assinatura: '' });
  const url = `/assinaturas/nutricao-registro/${registro.id}`;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(url, { ...OPCOES, onSuccess: onClose });
  };
  return (
    <Gaveta
      titulo="Assinar registro com ICP-Brasil"
      descricao={`Registro de ${quandoBR(registro.em)} do prontuário de ${plano.paciente}. A assinatura vale para este texto exato; se ele mudar, será preciso assinar uma nova versão.`}
      onClose={onClose}
    >
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Stack gap={1}>
            <span className="text-sm font-medium">1. Baixe o documento</span>
            <a className="text-sm text-primary underline" href={`${url}/documento`} download>Baixar o documento a assinar</a>
          </Stack>
          <Campo id="nut-p7s" rotulo="2. Envie a assinatura (.p7s) do seu assinador A1/A3" erro={form.errors.assinatura}>
            <Input
              id="nut-p7s"
              type="file"
              accept=".p7s,.txt,application/pkcs7-signature"
              onChange={(e) => {
                const arquivo = e.target.files?.[0];
                if (arquivo) void lerBase64(arquivo).then((b64) => form.setData('assinatura', b64));
              }}
            />
          </Campo>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || form.data.assinatura === ''}>Assinar</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}

function NovoRegistro({ plano, tipos, retifica, onClose }: { plano: PlanoNutricao; tipos: TipoRegistro[]; retifica: RegistroProntuario | null; onClose: () => void }) {
  const form = useForm({ tipo: retifica?.tipo ?? '', texto: '', retifica_id: retifica ? String(retifica.id) : '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/nutricao/planos/${plano.id}/registros`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Gaveta
      titulo={retifica ? 'Retificar registro' : 'Novo registro no prontuário'}
      descricao={retifica ? `O registro de ${quandoBR(retifica.em)} continua no prontuário; a retificação aponta para ele.` : 'O prontuário não se apaga nem se altera (Res. CFN 594/2017). Seu CRN fica gravado no registro.'}
      onClose={onClose}
    >
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="nut-tipo" rotulo="Parte do prontuário" erro={form.errors.tipo}>
            <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)} disabled={retifica !== null}>
              <SelectTrigger id="nut-tipo"><SelectValue placeholder="Escolha a parte" /></SelectTrigger>
              <SelectContent>
                {tipos.map((t) => <SelectItem key={t.tipo} value={t.tipo}>{t.rotulo}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Campo id="nut-texto" rotulo="Registro" erro={form.errors.texto ?? form.errors.retifica_id}>
            <Textarea id="nut-texto" rows={10} value={form.data.texto} onChange={(e) => form.setData('texto', e.target.value)} />
          </Campo>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || form.data.tipo === ''}>{retifica ? 'Incluir retificação' : 'Incluir registro'}</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}

function NovaMedida({ plano, ultima, onClose }: { plano: PlanoNutricao; ultima: Medida | null; onClose: () => void }) {
  const form = useForm({
    medido_em: hojeLocal(),
    peso_kg: '',
    altura_cm: ultima ? String(ultima.altura_cm) : '',
    cintura_cm: '',
    observacao: '',
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/nutricao/planos/${plano.id}/antropometria`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Gaveta titulo="Nova medida" descricao="O IMC é calculado a partir do peso e da altura. Medida errada se corrige com uma medida nova." onClose={onClose}>
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="nut-data" rotulo="Data da medida" erro={form.errors.medido_em}>
            <Input id="nut-data" type="date" value={form.data.medido_em} onChange={(e) => form.setData('medido_em', e.target.value)} />
          </Campo>
          <Grid gap={3} className="grid-cols-2">
            <Campo id="nut-peso" rotulo="Peso (kg)" erro={form.errors.peso_kg}>
              <Input id="nut-peso" inputMode="decimal" value={form.data.peso_kg} onChange={(e) => form.setData('peso_kg', e.target.value.replace(',', '.'))} />
            </Campo>
            <Campo id="nut-altura" rotulo="Altura (cm)" erro={form.errors.altura_cm}>
              <Input id="nut-altura" inputMode="decimal" value={form.data.altura_cm} onChange={(e) => form.setData('altura_cm', e.target.value.replace(',', '.'))} />
            </Campo>
          </Grid>
          <Campo id="nut-cintura" rotulo="Cintura (cm, opcional)" erro={form.errors.cintura_cm}>
            <Input id="nut-cintura" inputMode="decimal" value={form.data.cintura_cm} onChange={(e) => form.setData('cintura_cm', e.target.value.replace(',', '.'))} />
          </Campo>
          <Campo id="nut-obs" rotulo="Observação (opcional)" erro={form.errors.observacao}>
            <Input id="nut-obs" value={form.data.observacao} onChange={(e) => form.setData('observacao', e.target.value)} />
          </Campo>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing}>Registrar medida</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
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
export default function Prontuario({ plano, perfil, tipos, registros, medidas, recordatorios, plano_alimentar, taco_liberada, termo_telenutricao, suplementos }: Props) {
  const [aberto, setAberto] = useState<'registro' | 'medida' | null>(null);
  const [retifica, setRetifica] = useState<RegistroProntuario | null>(null);
  const [assinando, setAssinando] = useState<RegistroProntuario | null>(null);
  const [filtro, setFiltro] = useState<string>('todos');
  const ultima = medidas.length > 0 ? medidas[medidas.length - 1] ?? null : null;
  const rotulo = (tipo: string) => tipos.find((t) => t.tipo === tipo)?.rotulo ?? tipo;
  const visiveis = filtro === 'todos' ? registros : registros.filter((r) => r.tipo === filtro);
  const porId = (id: number | null) => (id === null ? undefined : registros.find((r) => r.id === id));
  const quandoOriginal = (id: number) => {
    const o = porId(id);
    return o ? quandoBR(o.em) : 'data anterior';
  };
  const fechar = () => {
    setAberto(null);
    setRetifica(null);
  };

  // Etapas do acompanhamento nutricional (perfil `nutricao` do protótipo saude/Dossie.dc.html), derivadas só
  // das partes do prontuário e das medidas que a tela já recebe; o diário do app ainda não chega aqui.
  const tem = (tipo: string) => registros.some((r) => r.tipo === tipo);
  const passos = [
    { titulo: 'Anamnese', feito: tem('anamnese') },
    { titulo: 'Antropometria', feito: medidas.length > 0 },
    { titulo: 'Diagnóstico nutricional', feito: tem('diagnostico') },
    { titulo: 'Conduta', feito: tem('conduta') },
    { titulo: 'Evolução', feito: tem('evolucao') },
  ];
  const proxima = passos.findIndex((p) => !p.feito);
  const etapas = passos.map((p, i): EtapaDossie => ({ titulo: p.titulo, estado: p.feito ? 'feito' : i === proxima ? 'agora' : 'depois' }));

  return (
    <div data-screen-label="Prontuário nutricional">
      <PageHeader
        title={plano.paciente}
        subtitle={`Prontuário nutricional · ${plano.linha} · basal em ${dataBR(plano.inicio)}`}
        actions={
          <Inline gap={2} align="center">
            <DossieQuemVe texto="Prontuário nutricional · nutricionistas da equipe" />
            <Button variant="outline" asChild><Link href="/nutricao"><ArrowLeft className="size-4" aria-hidden="true" /> Pacientes</Link></Button>
            {perfil.pode_escrever && (
              <>
                <Button variant="outline" onClick={() => setAberto('medida')}><Plus className="size-4" aria-hidden="true" /> Medida</Button>
                <Button onClick={() => setAberto('registro')}><Plus className="size-4" aria-hidden="true" /> Registro</Button>
              </>
            )}
          </Inline>
        }
      />
      <Grid gap={4} className="p-4 lg:grid-cols-[1fr_320px]">
        <Stack gap={4} data-contract="detalhe">
          <KpiGrid cols={4}>
            <KpiCard label="Peso atual (kg)" value={decimal1(ultima?.peso_kg)} icon="scale" description={ultima ? `em ${dataBR(ultima.medido_em)}` : 'sem medida'} />
            <KpiCard label="IMC" value={decimal1(ultima?.imc)} icon="activity" description={ultima ? FAIXAS_IMC[ultima.faixa_imc] : undefined} />
            <KpiCard label="Cintura (cm)" value={decimal1(ultima?.cintura_cm)} icon="ruler" />
            <KpiCard label="Registros" value={registros.length} icon="file-text" />
          </KpiGrid>

          <DossieFaixa titulo="Lado a lado:">
            antropometria, diagnóstico, conduta e evolução do paciente, sem apagar nada: corrigir é retificar. Só os nutricionistas da equipe leem.
          </DossieFaixa>

          <DossieTrilha
            titulo="Acompanhamento nutricional"
            meta={proxima === -1 ? 'todas as etapas feitas' : `etapa ${proxima + 1} de ${etapas.length} · próximo passo: ${etapas[proxima]?.titulo.toLowerCase() ?? ''}`}
            etapas={etapas}
          />

          <Stack gap={3} className={CARTAO} data-contract="nut-antropometria" aria-labelledby="nut-antro-titulo" asChild>
            <section>
              <Cabecalho titulo="Antropometria" id="nut-antro-titulo" />
              {medidas.length === 0 ? (
                <EmptyState icon="scale" title="Nenhuma medida ainda" description="Registre peso, altura e cintura; o gráfico mostra a evolução por data." />
              ) : (
                <>
                  <figure aria-label="Evolução do peso por data">
                    <Chart type="line" height={160} data={medidas.map((m) => ({ label: dataBR(m.medido_em), value: m.peso_kg }))} formatValue={(v) => `${decimal1(v)} kg`} />
                    <figcaption className="text-xs text-muted-foreground">Peso (kg) por data da medida</figcaption>
                  </figure>
                  <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                      <caption className="sr-only">Medidas antropométricas</caption>
                      <thead>
                        <tr className="text-left text-xs text-muted-foreground">
                          <th scope="col" className="py-1 font-medium">Data</th>
                          <th scope="col" className="py-1 text-right font-medium">Peso (kg)</th>
                          <th scope="col" className="py-1 text-right font-medium">Altura (cm)</th>
                          <th scope="col" className="py-1 text-right font-medium">IMC</th>
                          <th scope="col" className="py-1 text-right font-medium">Cintura (cm)</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {[...medidas].reverse().map((m) => (
                          <tr key={m.id}>
                            <td className="py-1.5 font-mono tabular-nums">{dataBR(m.medido_em)}</td>
                            <td className="py-1.5 text-right font-mono tabular-nums">{decimal1(m.peso_kg)}</td>
                            <td className="py-1.5 text-right font-mono tabular-nums">{decimal1(m.altura_cm)}</td>
                            <td className="py-1.5 text-right">
                              <Inline gap={2} align="center" justify="end">
                                <span className="font-mono tabular-nums">{decimal1(m.imc)}</span>
                                <Badge variant={VARIANTE_IMC[m.faixa_imc] ?? 'neutral'}>{FAIXAS_IMC[m.faixa_imc] ?? m.faixa_imc}</Badge>
                              </Inline>
                            </td>
                            <td className="py-1.5 text-right font-mono tabular-nums">{decimal1(m.cintura_cm)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </>
              )}
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="nut-plano-alimentar" aria-labelledby="nut-plano-alim-titulo" asChild>
            <section>
              <Cabecalho titulo="Plano alimentar e recordatório 24h" id="nut-plano-alim-titulo" />
              <PlanoAlimentarNutricao planoId={plano.id} plano={plano_alimentar} recordatorios={recordatorios} podeEscrever={perfil.pode_escrever} tacoLiberada={taco_liberada} />
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="nut-telenutricao" aria-labelledby="nut-tele-titulo" asChild>
            <section>
              <Cabecalho titulo="Telenutrição e suplementos" id="nut-tele-titulo" />
              <TelenutricaoNutricao planoId={plano.id} termo={termo_telenutricao} prescricoes={suplementos} podeEscrever={perfil.pode_escrever} />
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="nut-prontuario" aria-labelledby="nut-pront-titulo" asChild>
            <section>
              <Cabecalho titulo="Prontuário" id="nut-pront-titulo">
                <Select value={filtro} onValueChange={setFiltro}>
                  <SelectTrigger aria-label="Filtrar por parte do prontuário" className="w-56"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="todos">Todas as partes</SelectItem>
                    {tipos.map((t) => <SelectItem key={t.tipo} value={t.tipo}>{t.rotulo}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Cabecalho>
              {visiveis.length === 0 ? (
                <EmptyState icon="file-text" title="Nenhum registro ainda" description="Comece pela anamnese; depois o diagnóstico nutricional, a conduta e a evolução." />
              ) : (
                <Stack gap={0} divider asChild>
                  <ol>
                    {visiveis.map((r) => (
                      <Stack key={r.id} gap={1} className="py-3" asChild>
                        <li>
                          <Inline gap={2} align="center" justify="between" wrap>
                            <Inline gap={2} align="center" wrap>
                              <Badge variant={VARIANTE_TIPO[r.tipo] ?? 'neutral'}>{rotulo(r.tipo)}</Badge>
                              {r.retifica_id !== null && <Badge variant="warning">retificação</Badge>}
                              {r.assinatura.situacao === 'valida' && <Badge variant="success">assinado ICP-Brasil · v{r.assinatura.versao}</Badge>}
                              {r.assinatura.situacao === 'invalidada' && <Badge variant="danger">assinatura invalidada · assine nova versão</Badge>}
                              <span className="text-xs text-muted-foreground">
                                {r.autor} · <span className="font-mono tabular-nums">{r.crn}</span> · {quandoBR(r.em)}
                              </span>
                            </Inline>
                            {perfil.pode_escrever && (
                              <Inline gap={1}>
                                {r.meu && r.assinatura.situacao !== 'valida' && (
                                  <Button size="sm" variant="ghost" onClick={() => setAssinando(r)}>
                                    <FileSignature className="size-4" aria-hidden="true" /> Assinar
                                  </Button>
                                )}
                                <Button size="sm" variant="ghost" onClick={() => { setRetifica(r); setAberto('registro'); }}>
                                  <Pencil className="size-4" aria-hidden="true" /> Retificar
                                </Button>
                              </Inline>
                            )}
                          </Inline>
                          {r.retifica_id !== null && (
                            <p className="text-xs text-muted-foreground">Retifica o registro de {quandoOriginal(r.retifica_id)}.</p>
                          )}
                          <p className="whitespace-pre-wrap text-sm">{r.texto}</p>
                        </li>
                      </Stack>
                    ))}
                  </ol>
                </Stack>
              )}
            </section>
          </Stack>
        </Stack>

        <Stack gap={4}>
          <Stack gap={2} className={CARTAO} data-contract="nut-perfil" aria-labelledby="nut-perfil-titulo" asChild>
            <section>
              <h2 id="nut-perfil-titulo" className={ROTULO}>Seu perfil no conselho</h2>
              {perfil.pode_escrever ? (
                <p className="font-mono text-sm tabular-nums">{perfil.conselho} {perfil.registro}/{perfil.uf}</p>
              ) : (
                <p className="text-sm text-muted-foreground">
                  Seu número de CRN e a UF não estão na equipe deste plano. Você lê o prontuário, mas só escreve depois que o coordenador do caso
                  completar seu registro na Linha de cuidado.
                </p>
              )}
            </section>
          </Stack>
          <Stack gap={2} className={CARTAO} aria-labelledby="nut-sigilo-titulo" asChild>
            <section>
              <h2 id="nut-sigilo-titulo" className={ROTULO}>Sigilo</h2>
              <p className="text-sm text-muted-foreground">
                Só os nutricionistas da equipe deste plano veem este prontuário. Nada daqui vai para a equipe sem você publicar na Linha de cuidado.
              </p>
            </section>
          </Stack>
          <DossieCartao
            id="nut-regras"
            titulo="O que este dossiê guarda"
            meta="regras"
            linhas={[
              { titulo: 'Prontuário', sub: 'Anamnese, diagnóstico, conduta e evolução; corrigir cria uma retificação', selo: 'CFN 594/2017', variante: 'neutral' },
              { titulo: 'Antropometria', sub: 'Peso, altura e cintura por data; o IMC é calculado', selo: `${medidas.length} ${medidas.length === 1 ? 'medida' : 'medidas'}`, variante: 'neutral' },
              { titulo: 'Assinatura', sub: 'Cada registro leva o CRN de quem escreveu', selo: 'CRN', variante: 'success' },
            ]}
          />
        </Stack>
      </Grid>
      {aberto === 'registro' && <NovoRegistro plano={plano} tipos={tipos} retifica={retifica} onClose={fechar} />}
      {assinando && <AssinarRegistro plano={plano} registro={assinando} onClose={() => setAssinando(null)} />}
      {aberto === 'medida' && <NovaMedida plano={plano} ultima={ultima} onClose={fechar} />}
    </div>
  );
}

Prontuario.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;