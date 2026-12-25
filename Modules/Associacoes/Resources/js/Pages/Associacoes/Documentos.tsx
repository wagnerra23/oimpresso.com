// @memcofre
//   tela: /associacoes/documentos
//   module: Associacoes
//   stories: US-ASSOC-002 · ADR 0470 (UC-ASSOCD-00..03) · US-ASSOC-007/009 (UC-ASSOCD-07..12)
//   permissao: associacoes.access · enviar, tirar e trocar diretoria exigem associacoes.editar
//
// Documentos e diretoria (ADR 0470 · canvas AssocDocumentos). Grade dos documentos da associação com
// a validade (vence em N dias, vencido), envio de documento e "Trocar diretoria pela ata": a pessoa
// envia a ata e confirma os nomes e cargos (a leitura automática da ata fica fora deste lote).
// Os mesmos documentos alimentam a Prontidão do Painel e as exigências dos projetos da Captação.
import AppShellV2 from '@/Layouts/AppShellV2';
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Plus, Trash2, Upload, UserCog } from 'lucide-react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import { VazioPrimeiraVez } from './_components/VaziosDaGestao';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import AssociacaoHeader from './_components/AssociacaoHeader';
import { trilhaAssociacao } from './_components/trilhaAssociacao';
import { TIPOS_DOCUMENTO, dataBR, type DocumentoFicha, type Pendencia } from './_components/tipos';
import { Skeleton } from '@/Components/ui/skeleton';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { ErroDaAcao } from './_components/ErroDaAcao';
import { useAcao } from './_components/useAcao';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import {
  AvisosDeVencimento, BadgeSituacao, CadastrosOficiais, CatalogoDeTipos, ConferirDocumento, FilaDeConferencia, ProntidaoPorEsfera,
  type AConferir, type AvisoVencimento, type CadastroOficial, type Prontidao, type TipoCatalogo,
} from './_components/MotorDeDocumentos';

interface Membro { cargo: string; nome: string }
interface Props {
  pode_editar: boolean;
  associacao: { id: number; nome: string; diretoria: Membro[]; diretoria_atualizada_em: string | null; pendencia: Pendencia } | null;
  documentos: DocumentoFicha[];
  tipos: string[];
  cargos: string[];
  // US-ASSOC-007/009 (motor de documentos e prontidão).
  catalogo?: TipoCatalogo[];
  avisos?: AvisoVencimento[];
  a_conferir?: AConferir[];
  prontidao?: Prontidao | null;
  cadastros_oficiais?: CadastroOficial[];
}

type DocMotor = DocumentoFicha & { situacao?: string; recusa_motivo?: string | null; vistas?: number; substitui_id?: number | null };

/** Validade: vencido · vence em N dias (até 30) · válido até · sem validade. */
function BadgeValidade({ d }: { d: DocumentoFicha }) {
  if (!d.validade) return <Badge variant="neutral">Sem validade</Badge>;
  if (d.vencido) return <Badge variant="danger">Vencido</Badge>;
  const dias = Math.round((new Date(`${d.validade}T00:00:00`).getTime() - new Date(new Date().toDateString()).getTime()) / 86400000);
  if (dias <= 30) return <Badge variant="warning">Vence em {dias} {dias === 1 ? 'dia' : 'dias'}</Badge>;
  return <Badge variant="success">Válido</Badge>;
}

function EnviarDocumento({ associacaoId, tipos, tipoInicial, substitui, onClose }: { associacaoId: number; tipos: string[]; tipoInicial?: string; substitui?: number; onClose: () => void }) {
  const form = useForm<{ arquivo: File | null; tipo: string; descricao: string; validade: string; voltar: string; substitui_id: number | '' }>({ arquivo: null, tipo: tipoInicial ?? '', descricao: '', validade: '', voltar: 'documentos', substitui_id: substitui ?? '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/associacoes/${associacaoId}/documentos`, { forceFormData: true, preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar}>
          <Stack gap={4}>
            <SheetHeader>
              <SheetTitle>Enviar documento</SheetTitle>
              <SheetDescription>{substitui ? 'Versão nova: entra no lugar da anterior, que continua guardada.' : 'PDF ou foto, até 10 MB. A validade faz o aviso de "vence em N dias".'} Laudo e exame não entram aqui: ficam no app de saúde da pessoa.</SheetDescription>
            </SheetHeader>
            <Stack gap={3} className="mx-4">
              <Stack gap={1}>
                <Label>Tipo</Label>
                <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
                  <SelectTrigger aria-label="Tipo do documento"><SelectValue placeholder="Escolha" /></SelectTrigger>
                  <SelectContent>{tipos.map((t) => <SafeSelectItem key={t} value={t}>{TIPOS_DOCUMENTO[t] ?? t}</SafeSelectItem>)}</SelectContent>
                </Select>
                {form.errors.tipo && <Text size="xs" tone="destructive" role="alert">{form.errors.tipo}</Text>}
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="doc-desc">Descrição (opcional)</Label>
                <Input id="doc-desc" value={form.data.descricao} onChange={(e) => form.setData('descricao', e.target.value)} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="doc-validade">Validade (opcional)</Label>
                <Input id="doc-validade" type="date" value={form.data.validade} onChange={(e) => form.setData('validade', e.target.value)} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="doc-arquivo">Arquivo</Label>
                <Input id="doc-arquivo" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(e) => form.setData('arquivo', e.target.files?.[0] ?? null)} />
                {form.errors.arquivo && <Text size="xs" tone="destructive" role="alert">{form.errors.arquivo}</Text>}
              </Stack>
            </Stack>
            <SheetFooter>
              <Button type="submit" disabled={form.processing || !form.data.arquivo || !form.data.tipo}><Upload className="size-4" aria-hidden="true" /> Enviar</Button>
            </SheetFooter>
          </Stack>
        </form>
      </SheetContent>
    </Sheet>
  );
}
/** "Trocar diretoria pela ata": a pessoa confere os nomes lidos da ata e grava. */
function TrocarDiretoria({ associacaoId, atual, cargos, onClose, onEnviarAta }: { associacaoId: number; atual: Membro[]; cargos: string[]; onClose: () => void; onEnviarAta: () => void }) {
  const form = useForm<{ membros: Membro[] }>({ membros: atual.length ? atual : [{ cargo: 'Presidente', nome: '' }, { cargo: 'Vice-presidente', nome: '' }, { cargo: 'Tesoureira', nome: '' }, { cargo: 'Secretária', nome: '' }] });
  const muda = (i: number, campo: keyof Membro, v: string) => form.setData('membros', form.data.membros.map((m, j) => (j === i ? { ...m, [campo]: v } : m)));
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ membros: d.membros.filter((m) => m.nome.trim()) }));
    form.post(`/associacoes/${associacaoId}/diretoria/membros`, { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <form onSubmit={enviar}>
          <Stack gap={4}>
            <SheetHeader>
              <SheetTitle>Trocar diretoria pela ata</SheetTitle>
              <SheetDescription>Envie a ata de eleição em Documentos e confira aqui os nomes e cargos. A ata enviada fecha a pendência de diretoria.</SheetDescription>
            </SheetHeader>
            <Stack gap={3} className="mx-4">
              <Button type="button" variant="ghost" onClick={onEnviarAta}><Upload className="size-4" aria-hidden="true" /> Enviar a ata da eleição</Button>
              {form.data.membros.map((m, i) => (
                <Inline key={i} gap={2} align="end">
                  <Stack gap={1} className="w-40">
                    <Label className="text-xs">Cargo</Label>
                    <Select value={m.cargo} onValueChange={(v) => muda(i, 'cargo', v)}>
                      <SelectTrigger aria-label={`Cargo ${i + 1}`}><SelectValue /></SelectTrigger>
                      <SelectContent>{cargos.map((c) => <SafeSelectItem key={c} value={c}>{c}</SafeSelectItem>)}</SelectContent>
                    </Select>
                  </Stack>
                  <Stack gap={1} className="min-w-0 flex-1">
                    <Label htmlFor={`dir-${i}`} className="text-xs">Nome</Label>
                    <Input id={`dir-${i}`} value={m.nome} onChange={(e) => muda(i, 'nome', e.target.value)} />
                  </Stack>
                  <Button type="button" variant="ghost" size="sm" aria-label={`Tirar ${m.cargo}`} onClick={() => form.setData('membros', form.data.membros.filter((_, j) => j !== i))}><Trash2 className="size-4" aria-hidden="true" /></Button>
                </Inline>
              ))}
              <Button type="button" variant="ghost" size="sm" onClick={() => form.setData('membros', [...form.data.membros, { cargo: 'Outro', nome: '' }])}><Plus className="size-4" aria-hidden="true" /> Mais um cargo</Button>
              {form.errors.membros && <Text size="xs" tone="destructive" role="alert">{form.errors.membros}</Text>}
            </Stack>
            <SheetFooter>
              <Button type="submit" disabled={form.processing || !form.data.membros.some((m) => m.nome.trim())}>Confirmar diretoria</Button>
            </SheetFooter>
          </Stack>
        </form>
      </SheetContent>
    </Sheet>
  );
}

export default function Documentos({ pode_editar, associacao, documentos, tipos, cargos, catalogo = [], avisos = [], a_conferir, prontidao, cadastros_oficiais }: Props) {
  const [enviando, setEnviando] = useState<string | null>(null);
  const [substitui, setSubstitui] = useState<number | undefined>(undefined);
  const [trocando, setTrocando] = useState(false);
  const { erro: erroTirar, fecharErro, ocupado, enviar } = useAcao();
  const { pedir, dialogo } = useConfirmarAcao();
  if (associacao === null) {
    return (
      <div data-screen-label="Associação · Documentos e diretoria">

        <div data-contract="cabecalho">
          <AssociacaoHeader active="documentos" title="Documentos e diretoria" />
        </div>
        <EmptyState icon="folder-open" title="A ficha da associação ainda não existe" description="Cadastre a associação em Associações para enviar estatuto, ata e certidões." />
      </div>
    );
  }
  const vencendo = documentos.filter((d) => d.vencido || (d.validade && (new Date(`${d.validade}T00:00:00`).getTime() - Date.now()) / 86400000 <= 30)).length;
  const nomeDoc = (d: DocumentoFicha) => d.descricao || TIPOS_DOCUMENTO[d.tipo] || d.tipo;
  const tirar = (d: DocumentoFicha) => pedir({
    titulo: `Tirar "${nomeDoc(d)}" da lista?`,
    descricao: 'O documento sai da lista, mas continua guardado.',
    rotuloConfirmar: 'Tirar da lista',
    justificativa: { rotulo: 'Por que ele sai da lista?', minimo: 3, maximo: 255 },
    onConfirmar: (motivo) => enviar(`/associacoes/documentos/${d.id}/tirar`, { motivo: motivo ?? '' }),
  });

  return (
    <div data-screen-label="Associação · Documentos e diretoria">
      <AssociacaoHeader
        active="documentos"
        title="Documentos e diretoria"
        subtitle={`${documentos.length} documento${documentos.length === 1 ? '' : 's'}${vencendo ? ` · ${vencendo} vencido${vencendo === 1 ? '' : 's'} ou vencendo` : ''}`}
        badges={{ documentos: documentos.length }}
        actions={pode_editar ? <Button onClick={() => setEnviando('')}><Upload className="size-4" aria-hidden="true" /> Enviar documento</Button> : undefined}
      />
      {dialogo}
      {erroTirar && <div className="px-4 pt-4"><ErroDaAcao mensagem={erroTirar} onFechar={fecharErro} /></div>}
      <Grid cols={3} gap={4} className="p-4">
        <Card className="col-span-3 p-0 lg:col-span-2" data-contract="documentos">
          {documentos.length === 0 ? (
            <VazioPrimeiraVez
              icone="folder-open"
              titulo="Nenhum documento enviado"
              descricao="Comece pelo estatuto, a ata de eleição da diretoria, o cartão CNPJ e as certidões. A Prontidão mostra o que cada oportunidade exige."
              acao={pode_editar ? <Button onClick={() => setEnviando('')}><Upload className="size-4" aria-hidden="true" /> Enviar documento</Button> : undefined}
            />
          ) : (
            <div className="overflow-x-auto"><table className="w-full text-sm">
              <caption className="sr-only">Documentos da associação</caption>
              <thead className="border-b border-border text-left text-xs text-muted-foreground">
                <tr><th scope="col" className="p-3">Documento</th><th scope="col" className="p-3">Validade</th><th scope="col" className="p-3">Situação</th><th scope="col" className="p-3 text-right">Ações</th></tr>
              </thead>
              <tbody>
                {documentos.map((d) => (
                  <tr key={d.id} className="border-b border-border">
                    <td className="p-3"><Stack gap={0}><Text size="sm" weight="medium">{TIPOS_DOCUMENTO[d.tipo] ?? d.tipo}</Text>{d.descricao && <Text size="xs" tone="muted">{d.descricao}</Text>}</Stack></td>
                    <td className="p-3 tabular-nums">{d.validade ? dataBR(d.validade) : 'sem validade'}</td>
                    <td className="p-3">
                      <Inline gap={1} wrap>
                        <BadgeValidade d={d} />
                        {(d as DocMotor).situacao && <BadgeSituacao situacao={(d as DocMotor).situacao as string} />}
                      </Inline>
                      {(d as DocMotor).recusa_motivo && <Text size="xs" tone="destructive">{(d as DocMotor).recusa_motivo}</Text>}
                    </td>
                    <td className="p-3">
                      <Inline gap={1} justify="end" wrap>
                        <Button variant="ghost" size="sm" asChild><a href={d.url} target="_blank" rel="noreferrer" aria-label={`Abrir ${nomeDoc(d)} (nova aba)`}>Abrir</a></Button>
                        {pode_editar && (d as DocMotor).situacao && <ConferirDocumento id={d.id} situacao={(d as DocMotor).situacao as string} />}
                        {pode_editar && <Button variant="ghost" size="sm" aria-label={`Versão nova de ${nomeDoc(d)}`} onClick={() => { setSubstitui(d.id); setEnviando(d.tipo); }}>Versão nova</Button>}
                        {pode_editar && <Button variant="ghost" size="sm" disabled={ocupado} aria-label={`Tirar ${nomeDoc(d)} da lista`} onClick={() => tirar(d)}>Tirar</Button>}
                      </Inline>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table></div>
          )}
        </Card>
        <Card className="col-span-3 p-4 lg:col-span-1" data-contract="diretoria">
          <Stack gap={3}>
            <Inline justify="between" gap={2}>
              <Stack gap={0}>
                <Text weight="semibold">Diretoria</Text>
                <Text size="xs" tone="muted">Mandato atual{associacao.diretoria_atualizada_em ? ` · ata de ${dataBR(associacao.diretoria_atualizada_em)}` : ''}</Text>
              </Stack>
              {pode_editar && <Button variant="ghost" size="sm" onClick={() => setTrocando(true)}><UserCog className="size-4" aria-hidden="true" /> Trocar pela ata</Button>}
            </Inline>
            {associacao.pendencia.estado !== 'em_dia' && (
              <Badge variant={associacao.pendencia.estado === 'atrasada' ? 'danger' : 'warning'}>
                {associacao.pendencia.estado === 'atrasada' ? `Ata atrasada há ${associacao.pendencia.dias_atraso} dias` : `Ata nova até ${dataBR(associacao.pendencia.vence_em)}`}
              </Badge>
            )}
            {associacao.diretoria.length === 0 ? (
              <Text size="sm" tone="muted">Os nomes da diretoria entram pela ata de eleição.</Text>
            ) : (
              <Stack gap={0} divider>
                {associacao.diretoria.map((m) => (
                  <Stack key={`${m.cargo}-${m.nome}`} gap={0} className="py-2">
                    <Text size="sm" weight="medium">{m.nome}</Text>
                    <Text size="xs" tone="muted">{m.cargo}</Text>
                  </Stack>
                ))}
              </Stack>
            )}
          </Stack>
        </Card>
      </Grid>
      <Grid cols={2} gap={4} className="px-4 pb-4" data-contract="motor-documentos">
        <Stack gap={4} className="col-span-2 lg:col-span-1">
          <AvisosDeVencimento avisos={avisos} />
          <DeferredComErro data="a_conferir" titulo="Não foi possível carregar os documentos a conferir." fallback={<Skeleton className="h-32 w-full rounded-lg" />}>
            <FilaDeConferencia itens={a_conferir ?? []} podeEditar={pode_editar} />
          </DeferredComErro>
          <CatalogoDeTipos catalogo={catalogo} />
        </Stack>
        <Stack gap={4} className="col-span-2 lg:col-span-1">
          <DeferredComErro data="prontidao" titulo="Não foi possível carregar a prontidão." fallback={<Skeleton className="h-48 w-full rounded-lg" />}>
            <ProntidaoPorEsfera p={prontidao ?? null} />
          </DeferredComErro>
          <DeferredComErro data="cadastros_oficiais" titulo="Não foi possível carregar os cadastros oficiais." fallback={<Skeleton className="h-32 w-full rounded-lg" />}>
            <CadastrosOficiais itens={cadastros_oficiais ?? []} podeEditar={pode_editar} />
          </DeferredComErro>
        </Stack>
      </Grid>
      {enviando !== null && <EnviarDocumento associacaoId={associacao.id} tipos={tipos} tipoInicial={enviando || undefined} substitui={substitui} onClose={() => { setEnviando(null); setSubstitui(undefined); }} />}
      {trocando && <TrocarDiretoria associacaoId={associacao.id} atual={associacao.diretoria} cargos={cargos} onClose={() => setTrocando(false)} onEnviarAta={() => { setTrocando(false); setEnviando('ata_diretoria'); }} />}
    </div>
  );
}

Documentos.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Documentos e diretoria')}>{page}</AppShellV2>;