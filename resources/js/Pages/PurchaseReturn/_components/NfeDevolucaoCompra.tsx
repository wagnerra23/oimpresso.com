// PurchaseReturn · seção "NF-e de devolução" da gaveta (onda 6 do roteiro Devolução V3.2).
//
// NF-e de saída (finalidade 4, devolução) da ocorrência DC-xxxx ao fornecedor, referenciando a nota de
// entrada item a item. A gaveta mostra a situação (emitida, recusada, indisponível e por quê), deixa
// ajustar o regime e os parâmetros enquanto não há nota, mostra a prévia (itens, totais, texto
// complementar, alertas e o XML), emite e cancela a NF-e autorizada.
//
// REGRA MESTRE: a tela não calcula nem formata valor; tudo vem do servidor
// (DevolucaoCompraController::previaNfe → DevolucaoCompraService::previaDaOcorrencia).

import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { buscar, enviar } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';
import ParametrosFiscaisCompra, { ImportarXmlDaNota } from './ParametrosFiscaisCompra';
import { parametrosIniciais, type FiscalCompra, type ParametrosFiscais } from './fiscalCompra';

interface NotaNfe {
  id: number;
  numero: string;
  serie: string;
  status: string;
  chave: string | null;
  motivo: string | null;
}

/** Paridade NfeDaDevolucaoCompra::gaveta. */
export interface NfeDaGaveta {
  emitida: NotaNfe | null;
  recusa: NotaNfe | null;
  disponivel: boolean;
  motivo: string | null;
  avisos: string[];
  pode_cancelar: boolean;
  fiscal: FiscalCompra | null;
}

interface ItemPrevia {
  n_item: number;
  descricao: string;
  cfop: string;
  cst_origem: string;
  cst: string;
  quantidade: number;
  quantidade_texto: string;
  unidade: string;
  valor_texto: string;
  icms: number;
  icms_texto: string;
  st: number;
  st_texto: string;
  st_retido_outras: number;
  st_retido_outras_texto: string;
  ipi: number;
  ipi_texto: string;
  ipi_devol: number;
  ipi_devol_texto: string;
  pis: number;
  pis_texto: string;
  cofins: number;
  cofins_texto: string;
  notas: string[];
}
interface Alerta {
  tipo: 'info' | 'aviso';
  titulo: string;
  texto: string;
  uc: string | null;
}
interface PreviaNfe {
  origem: { numero: string; serie: string; data: string; chave: string };
  referencia: 'item' | 'cabecalho';
  regime: { rotulo: string };
  natureza: string;
  id_dest: number;
  ind_final: number;
  destinatario: { nome: string; documento: string; uf: string };
  itens: ItemPrevia[];
  totais: Record<string, number>;
  totais_texto: Record<string, string>;
  ucs: Record<string, string>;
  alertas: Alerta[];
  notas: string[];
  inf_cpl: string;
  avisos: string[];
  xml: string | null;
  erro_xml: string | null;
}

const STATUS_NFE: Record<string, string> = {
  autorizada: 'Autorizada',
  pendente: 'Pendente',
  enviando: 'Enviando',
  contingencia: 'Em contingência',
  rejeitada: 'Rejeitada',
  erro_envio: 'Erro no envio',
  denegada: 'Denegada',
  cancelada: 'Cancelada',
  inutilizada: 'Inutilizada',
};

/** Linhas dos totais, na ordem do DANFE; só as que têm valor aparecem (o servidor manda o texto). */
const LINHAS_TOTAIS: [string, string][] = [
  ['produtos', 'Produtos'],
  ['frete', 'Frete'],
  ['seguro', 'Seguro'],
  ['desconto', 'Desconto'],
  ['outras', 'Outras despesas'],
  ['base_icms', 'Base do ICMS'],
  ['icms', 'ICMS'],
  ['base_st', 'Base do ICMS-ST'],
  ['st', 'ICMS-ST'],
  ['fcp_st', 'FCP-ST'],
  ['ipi', 'IPI'],
  ['ipi_devol', 'IPI devolvido'],
  ['pis', 'PIS'],
  ['cofins', 'COFINS'],
];

const recarregar = () => router.reload({ only: ['abas', 'kpis', 'ocorrencias', 'detalhe'] });

export default function NfeDevolucaoCompra({ ocorrenciaId, compraId, nfe }: { ocorrenciaId: number; compraId: number; nfe: NfeDaGaveta }) {
  const [previa, setPrevia] = useState<PreviaNfe | null>(null);
  const [carregando, setCarregando] = useState(false);
  const [verXml, setVerXml] = useState(false);
  const [ajustando, setAjustando] = useState(false);
  const [parametros, setParametros] = useState<ParametrosFiscais | null>(nfe.fiscal ? parametrosIniciais(nfe.fiscal) : null);
  const [cancelandoNfe, setCancelandoNfe] = useState(false);
  const [justificativa, setJustificativa] = useState('');

  useEffect(() => {
    setPrevia(null);
    setVerXml(false);
    setAjustando(false);
    setCancelandoNfe(false);
    setJustificativa('');
    setParametros(nfe.fiscal ? parametrosIniciais(nfe.fiscal) : null);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ocorrenciaId]);

  const verPrevia = async () => {
    setCarregando(true);
    const r = await buscar<PreviaNfe>(`/purchase-return/ocorrencia/${ocorrenciaId}/nfe/previa`);
    setCarregando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    setPrevia(r.dados);
  };

  const guardarParametros = async () => {
    if (!parametros) return;
    setCarregando(true);
    const r = await enviar(`/purchase-return/ocorrencia/${ocorrenciaId}/fiscal`, 'POST', { fiscal: parametros });
    setCarregando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(r.mensagem);
    setAjustando(false);
    setPrevia(null);
    recarregar();
  };

  const emitir = async () => {
    setCarregando(true);
    const r = await enviar(`/purchase-return/ocorrencia/${ocorrenciaId}/nfe`, 'POST');
    setCarregando(false);
    if (r.ok) toast.success(r.mensagem);
    else toast.error(r.mensagem);
    setPrevia(null);
    recarregar();
  };

  const cancelarNfe = async () => {
    setCarregando(true);
    const r = await enviar(`/purchase-return/ocorrencia/${ocorrenciaId}/nfe/cancelar`, 'POST', { justificativa: justificativa.trim() });
    setCarregando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(r.mensagem);
    setCancelandoNfe(false);
    recarregar();
  };

  return (
    <section aria-labelledby="gav-nfe" data-contract="nfe-devolucao">
      <h3 id="gav-nfe" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">
        NF-e de devolução
      </h3>

      {nfe.emitida ? (
        <Stack gap={2} data-contract="nfe-emitida">
          {nfe.avisos.map((a) => (
            <p key={a} className="text-xs text-warning-fg" data-contract="nfe-valor-diferente">
              {a}
            </p>
          ))}
          <Inline gap={2}>
            <Badge variant={nfe.emitida.status === 'autorizada' ? 'success' : 'warning'}>{STATUS_NFE[nfe.emitida.status] ?? nfe.emitida.status}</Badge>
            <span className="font-mono">
              nº {nfe.emitida.numero} · série {nfe.emitida.serie}
            </span>
          </Inline>
          {nfe.emitida.chave && <span className="break-all font-mono text-xs text-muted-foreground">{nfe.emitida.chave}</span>}
          {nfe.emitida.status !== 'autorizada' && nfe.emitida.motivo && <span className="text-xs text-muted-foreground">{nfe.emitida.motivo}</span>}
          <span className="text-xs text-muted-foreground">Com a NF-e valendo, a devolução só cancela depois de cancelar a nota.</span>
          {nfe.pode_cancelar &&
            (cancelandoNfe ? (
              <Stack gap={1} data-contract="nfe-cancelar">
                <Label htmlFor="nfe-justificativa">Justificativa do cancelamento (15 a 255 letras)</Label>
                <Textarea id="nfe-justificativa" rows={2} maxLength={255} value={justificativa} onChange={(e) => setJustificativa(e.target.value)} />
                <span className="text-xs text-muted-foreground">Vai para a SEFAZ, que confere o prazo. A devolução continua valendo e pode emitir outra nota.</span>
                <Inline gap={2}>
                  <Button size="sm" variant="destructive" disabled={carregando || justificativa.trim().length < 15} onClick={cancelarNfe}>
                    Confirmar cancelamento da NF-e
                  </Button>
                  <Button size="sm" variant="ghost" onClick={() => setCancelandoNfe(false)}>
                    Voltar
                  </Button>
                </Inline>
              </Stack>
            ) : (
              <Button size="sm" variant="outline" className="self-start" onClick={() => setCancelandoNfe(true)} data-contract="nfe-cancelar-abrir">
                Cancelar NF-e
              </Button>
            ))}
        </Stack>
      ) : (
        <Stack gap={2}>
          {nfe.recusa && (
            <p className="text-xs text-destructive" data-contract="nfe-recusa">
              A última tentativa (nº {nfe.recusa.numero}) foi {(STATUS_NFE[nfe.recusa.status] ?? nfe.recusa.status).toLowerCase()}
              {nfe.recusa.motivo ? `: ${nfe.recusa.motivo}` : '.'}
            </p>
          )}
          {!nfe.disponivel && (
            <p className="text-xs text-muted-foreground" data-contract="nfe-indisponivel">
              {nfe.motivo}
            </p>
          )}
          {nfe.fiscal?.situacao === 'sem_xml' && (
            <ImportarXmlDaNota compraId={compraId} onGuardado={() => recarregar()} />
          )}
          {nfe.avisos.map((a) => (
            <p key={a} className="text-xs text-warning-fg" data-contract="nfe-aviso">
              {a}
            </p>
          ))}

          {nfe.fiscal && nfe.fiscal.situacao === 'com_xml' && parametros && (
            ajustando ? (
              <Stack gap={2} className="rounded-md border border-[var(--border-2)] p-3">
                <ParametrosFiscaisCompra fiscal={nfe.fiscal} valor={parametros} onChange={setParametros} idPrefixo={`gav-${ocorrenciaId}`} />
                <Inline gap={2}>
                  <Button size="sm" disabled={carregando} onClick={guardarParametros} data-contract="nfe-guardar-parametros">
                    Guardar parâmetros
                  </Button>
                  <Button size="sm" variant="ghost" onClick={() => setAjustando(false)}>
                    Voltar
                  </Button>
                </Inline>
              </Stack>
            ) : (
              <p className="text-xs text-muted-foreground">
                {nfe.fiscal.regime.rotulo} · {nfe.fiscal.finalidades[parametros.finalidade] ?? parametros.finalidade}
                {parametros.motivo ? ` · ${parametros.motivo}` : ''}
              </p>
            )
          )}

          <Inline gap={2} wrap>
            {nfe.fiscal?.situacao === 'com_xml' && !ajustando && (
              <Button size="sm" variant="ghost" onClick={() => setAjustando(true)} data-contract="nfe-ajustar">
                Regime e parâmetros
              </Button>
            )}
            {nfe.disponivel && (
              <>
                <Button size="sm" variant="outline" disabled={carregando} onClick={verPrevia} data-contract="nfe-ver-previa">
                  Ver prévia da nota
                </Button>
                <Button size="sm" disabled={carregando || ajustando} onClick={emitir} data-contract="nfe-emitir">
                  Emitir NF-e de devolução
                </Button>
              </>
            )}
          </Inline>
        </Stack>
      )}

      {previa && !nfe.emitida && (
        <Stack gap={2} className="mt-3 rounded-md border border-[var(--border-2)] p-3" data-contract="nfe-previa">
          <p className="text-xs">
            {previa.natureza} · referencia a NF-e nº {previa.origem.numero} série {previa.origem.serie} de {previa.origem.data}
            {previa.referencia === 'item' ? ', item a item' : ', no cabeçalho'}. Base e alíquotas vêm da nota do fornecedor.
          </p>
          <p className="text-xs text-muted-foreground">
            Destinatário: {previa.destinatario.nome} · {previa.destinatario.documento} · {previa.destinatario.uf} · {previa.regime.rotulo}
            {previa.ind_final === 1 ? ' · consumidor final' : ''}
          </p>
          {previa.alertas.map((a) => (
            <div
              key={a.titulo}
              className={`rounded border p-2 text-xs ${a.tipo === 'aviso' ? 'border-warning/40 bg-warning-soft' : 'border-[var(--border-2)] bg-muted'}`}
              data-contract="nfe-alerta"
            >
              <strong className="block">
                {a.uc ? `${a.uc} · ` : ''}
                {a.titulo}
              </strong>
              {a.texto}
            </div>
          ))}
          {previa.avisos.map((a) => (
            <p key={a} className="text-xs text-warning-fg">
              {a}
            </p>
          ))}
          <table className="w-full text-xs" aria-label="Itens da NF-e de devolução">
            <thead>
              <tr className="text-left text-muted-foreground">
                <th className="font-normal">Item</th>
                <th className="font-normal">CFOP</th>
                <th className="text-right font-normal">Qtd.</th>
                <th className="text-right font-normal">Valor</th>
              </tr>
            </thead>
            <tbody>
              {previa.itens.map((i) => (
                <tr key={i.n_item} className="align-top" data-contract="nfe-previa-item">
                  <td className="min-w-0 break-words pr-2">
                    {i.n_item} · {i.descricao}
                    <span className="block text-muted-foreground">
                      CST {i.cst_origem} → {i.cst} · ICMS {i.icms_texto}
                      {i.st > 0 ? ` · ST ${i.st_texto}` : ''}
                      {i.st_retido_outras > 0 ? ` · ST retido ${i.st_retido_outras_texto}` : ''}
                      {i.ipi > 0 ? ` · IPI ${i.ipi_texto}` : ''}
                      {i.ipi_devol > 0 ? ` · IPI devolvido ${i.ipi_devol_texto}` : ''}
                      {i.pis > 0 ? ` · PIS ${i.pis_texto} · COFINS ${i.cofins_texto}` : ''}
                    </span>
                    {i.notas.map((n) => (
                      <span key={n} className="block text-muted-foreground">
                        {n}
                      </span>
                    ))}
                  </td>
                  <td className="font-mono">{i.cfop}</td>
                  <td className="text-right font-mono">
                    {i.quantidade_texto} {i.unidade}
                  </td>
                  <td className="text-right font-mono">{i.valor_texto}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <Grid asChild gap={1} className="grid-cols-[1fr_auto] gap-x-4 text-xs">
            <dl data-contract="nfe-previa-totais">
              {LINHAS_TOTAIS.filter(([k]) => (previa.totais[k] ?? 0) > 0).map(([k, rotulo]) => (
                <div key={k} className="contents">
                  <dt>{rotulo}</dt>
                  <dd className="text-right font-mono">{previa.totais_texto[k]}</dd>
                </div>
              ))}
              <dt className="font-semibold">Total da nota</dt>
              <dd className="text-right font-mono font-semibold">{previa.totais_texto.nota}</dd>
              {(previa.totais.difal_entrada ?? 0) > 0 && (
                <>
                  <dt className="text-muted-foreground">DIFAL da entrada (só no texto)</dt>
                  <dd className="text-right font-mono text-muted-foreground">{previa.totais_texto.difal_entrada}</dd>
                </>
              )}
            </dl>
          </Grid>
          <Stack gap={1}>
            <span className="text-xs font-semibold">Texto complementar</span>
            <p className="whitespace-pre-wrap break-words text-xs text-muted-foreground" data-contract="nfe-inf-cpl">
              {previa.inf_cpl}
            </p>
          </Stack>
          {previa.xml ? (
            <>
              <Button size="sm" variant="ghost" className="self-start" onClick={() => setVerXml((v) => !v)}>
                {verXml ? 'Esconder XML' : 'Ver XML'}
              </Button>
              {verXml && (
                <pre className="max-h-64 overflow-auto whitespace-pre-wrap break-all rounded bg-muted p-2 font-mono text-xs" data-contract="nfe-xml">
                  {previa.xml}
                </pre>
              )}
            </>
          ) : (
            previa.erro_xml && <p className="text-xs text-destructive">O XML não pôde ser montado: {previa.erro_xml}</p>
          )}
        </Stack>
      )}
    </section>
  );
}
