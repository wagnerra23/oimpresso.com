// @memcofre
//   tela: /juridico/casos/{id}
//   module: Juridico
//   stories: US-JURIDICO-001, US-JURIDICO-003, US-JURIDICO-004, US-JURIDICO-005, US-JURIDICO-007 (UC-JURC-01..14)
//   permissao: juridico.access + ser o advogado escolhido pelo associado, com a autorização ativa
//
// O caso (PT-03 · ADR 0461). Só as partes do dossiê que o associado liberou, lidas na hora do módulo dono
// (Direitos, ServicoSocial). CNIS lido do texto do extrato, com tempo sem concomitância e exportação para a
// ferramenta de cálculo do advogado — nenhum valor de benefício é calculado aqui. Procuração e contrato com
// assinatura ICP-Brasil (.p7s) conferida no servidor. Prazos com vencimento calculado no servidor e, se o associado
// pediu, aviso dele pelo WhatsApp só com a data e o que levar (US-JURIDICO-007).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import { ArrowLeft } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { fmtDataBr } from '@/Lib/datetime-br';
import {
  ROTULO_ESCOPO_CURTO,
  type AvisoWhatsappDoCaso,
  type CasoJuridico,
  type DocumentoJuridico,
  type ModeloJuridico,
  type Opcao,
  type ParteDoDossie,
  type PrazoJuridico,
  type SimulacaoLc142,
  type TipoDePrazo,
} from './_components/tipos';
import { CampoJuridico, SecaoCnis, SecaoDocumentos, SecaoJuridica, SecaoPrazos } from './_components/AcoesDoCaso';

const OPCOES = { preserveScroll: true, preserveState: true };

interface Props {
  caso: CasoJuridico;
  aviso: string;
  tipos: Opcao[];
  situacoes: Opcao[];
  resultados: Opcao[];
  dossie: Record<string, ParteDoDossie>;
  pode_importar_cnis: boolean;
  simulacao: SimulacaoLc142 | null;
  destinos: Opcao[];
  modelos: ModeloJuridico[];
  poderes_padrao: string;
  documentos: DocumentoJuridico[];
  tipos_prazo: TipoDePrazo[];
  prazos: PrazoJuridico[];
  aviso_whatsapp: AvisoWhatsappDoCaso;
}



function SituacaoDoCaso({ caso, tipos, situacoes, resultados }: { caso: CasoJuridico; tipos: Opcao[]; situacoes: Opcao[]; resultados: Opcao[] }) {
  // O resultado só existe no caso encerrado (US-JURIDICO-008): é o que o relatório da associação conta.
  const form = useForm({ tipo: caso.tipo, situacao: caso.situacao, resultado: caso.resultado ?? '' });
  const encerrando = form.data.situacao === 'encerrado';
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/casos/${caso.id}/situacao`, OPCOES);
  };
  return (
    <Grid gap={3} className="grid-cols-1 md:grid-cols-4 items-end" asChild>
      <form onSubmit={enviar}>
        <CampoJuridico id="jr-tipo" rotulo="Tipo do caso" erro={form.errors.tipo}>
          <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
            <SelectTrigger id="jr-tipo"><SelectValue /></SelectTrigger>
            <SelectContent>{tipos.map((t) => <SelectItem key={t.valor} value={t.valor}>{t.rotulo}</SelectItem>)}</SelectContent>
          </Select>
        </CampoJuridico>
        <CampoJuridico id="jr-situacao" rotulo="Situação" erro={form.errors.situacao}>
          <Select value={form.data.situacao} onValueChange={(v) => form.setData('situacao', v)}>
            <SelectTrigger id="jr-situacao"><SelectValue /></SelectTrigger>
            <SelectContent>{situacoes.map((s) => <SelectItem key={s.valor} value={s.valor}>{s.rotulo}</SelectItem>)}</SelectContent>
          </Select>
        </CampoJuridico>
        {encerrando ? (
          <CampoJuridico id="jr-resultado" rotulo="Resultado" erro={form.errors.resultado}>
            <Select value={form.data.resultado} onValueChange={(v) => form.setData('resultado', v)}>
              <SelectTrigger id="jr-resultado"><SelectValue placeholder="Escolha o resultado" /></SelectTrigger>
              <SelectContent>{resultados.map((r) => <SelectItem key={r.valor} value={r.valor}>{r.rotulo}</SelectItem>)}</SelectContent>
            </Select>
          </CampoJuridico>
        ) : (
          <span aria-hidden="true" />
        )}
        <Inline justify="end">
          <Button type="submit" variant="outline" disabled={form.processing || !form.isDirty}>Salvar</Button>
        </Inline>
      </form>
    </Grid>
  );
}

/**
 * Avisos pelo WhatsApp (US-JURIDICO-007): só a associada decide se quer receber. A equipe da associação registra o
 * pedido dela (fica no registro de acessos); o advogado vê o estado e marca, prazo a prazo, o que avisar.
 */
function AvisosWhatsapp({ aviso }: { aviso: AvisoWhatsappDoCaso }) {
  return (
    <SecaoJuridica titulo="Avisos pelo WhatsApp" id="avisos-whatsapp">
      <Stack gap={2} data-contract="aviso-prazo-pedido">
        <p className="text-xs text-muted-foreground">Só a associada decide se quer receber.</p>
        <Inline gap={2} align="center">
          <Switch
            id="jr-avisos-pedido"
            checked={aviso.pediu}
            disabled={!aviso.pode_registrar}
            onCheckedChange={(v) => router.patch(`/juridico/autorizacoes/${aviso.autorizacao_id}/avisos`, { avisos_whatsapp: v === true }, OPCOES)}
          />
          <Label htmlFor="jr-avisos-pedido">A associada pediu avisos de prazo</Label>
        </Inline>
        <p className="text-xs text-muted-foreground">
          {aviso.pode_registrar
            ? 'Marque só se ela pediu; fica no registro de acessos.'
            : 'Quem registra o pedido é a equipe da associação; fica no registro de acessos.'}
        </p>
      </Stack>
    </SecaoJuridica>
  );
}

function ParteDossie({ chave, parte, casoId }: { chave: string; parte: ParteDoDossie; casoId: number }) {
  if (!parte.disponivel) {
    return <p className="text-sm text-muted-foreground">{parte.rotulo}: módulo não instalado nesta associação.</p>;
  }
  if (parte.itens.length === 0) {
    return <p className="text-sm text-muted-foreground">{parte.rotulo}: nada registrado ainda.</p>;
  }
  return (
    <Stack gap={1}>
      <h3 className="text-sm font-medium">{parte.rotulo}</h3>
      <ul className="text-sm">
        {parte.itens.map((item) => {
          const id = Number(item.id);
          if (chave === 'dossie') {
            return (
              <li key={id}>
                {String(item.tipo)} · {String(item.situacao)}
                {item.resultado ? ` · ${String(item.resultado)}` : ''}
                {item.protocolado_em ? ` · protocolado em ${fmtDataBr(String(item.protocolado_em))}` : ''}
              </li>
            );
          }
          if (chave === 'documentos') {
            return (
              <li key={id}>
                <a className="underline" href={`/juridico/casos/${casoId}/dossie/documentos/${id}`} target="_blank" rel="noreferrer">
                  {String(item.modelo)}
                </a>{' '}
                · {fmtDataBr(String(item.criado_em ?? ''))}
              </li>
            );
          }
          if (chave === 'laudo_conjunto') {
            return (
              <li key={id}>
                Laudo conjunto concluído em {fmtDataBr(String(item.concluido_em ?? ''))}: {String(item.conclusao)}
              </li>
            );
          }
          return <li key={id}>Lido em {fmtDataBr(String(item.lido_em ?? ''))} (veja a seção CNIS)</li>;
        })}
      </ul>
    </Stack>
  );
}


export default function JuridicoCaso(props: Props) {
  const { caso, aviso, dossie, documentos, prazos } = props;
  const partesDossie = Object.entries(dossie).filter(([k]) => k !== 'cnis');

  return (
    <div data-screen-label="Jurídico · caso">
      <div data-contract="cabecalho">
        <PageHeader title={caso.associado} subtitle={`Autorizado em ${fmtDataBr(caso.autorizado_em)} · ${caso.meio}`} />
      </div>
      <Stack gap={4} className="p-4">
        <Inline gap={2}>
          <Link href="/juridico" className="inline-flex items-center gap-1 text-sm underline">
            <ArrowLeft className="size-4" aria-hidden /> Caixa de casos
          </Link>
        </Inline>
        <p data-contract="aviso-oab" className="text-xs text-muted-foreground">{aviso}</p>

        <SecaoJuridica titulo="Autorização do associado" id="autorizacao">
          <Grid gap={2} className="grid-cols-[max-content_1fr] text-sm" asChild>
            <dl>
              <dt className="text-muted-foreground">Finalidade</dt>
              <dd>{caso.finalidade}</dd>
              <dt className="text-muted-foreground">Partes liberadas</dt>
              <dd>{caso.escopo.map((e) => ROTULO_ESCOPO_CURTO[e] ?? e).join(', ')}</dd>

            </dl>
          </Grid>
          <SituacaoDoCaso caso={caso} tipos={props.tipos} situacoes={props.situacoes} resultados={props.resultados} />
        </SecaoJuridica>

        <SecaoJuridica titulo="Dossiê liberado" id="dossie">
          {partesDossie.length === 0 ? (
            <p className="text-sm text-muted-foreground">O associado liberou só o CNIS.</p>
          ) : (
            partesDossie.map(([chave, parte]) => <ParteDossie key={chave} chave={chave} parte={parte} casoId={caso.id} />)
          )}
        </SecaoJuridica>

        <SecaoCnis casoId={caso.id} paginaUrl={`/juridico/casos/${caso.id}`} parte={dossie.cnis} pode={props.pode_importar_cnis} destinos={props.destinos} simulacao={props.simulacao} />

        <SecaoDocumentos casoId={caso.id} documentos={documentos} modelos={props.modelos} poderesPadrao={props.poderes_padrao} />

        <AvisosWhatsapp aviso={props.aviso_whatsapp} />

        <SecaoPrazos casoId={caso.id} prazos={prazos} tipos={props.tipos_prazo} aviso={props.aviso_whatsapp} />
      </Stack>
    </div>
  );
}

JuridicoCaso.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
