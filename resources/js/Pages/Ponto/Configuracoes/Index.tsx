// @docvault
//   tela: /ponto/configuracoes
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-005
//   rules: R-PONT-001, R-PONT-006
//   tests: Modules/PontoWr2/Tests/Feature/ConfiguracoesIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import { Inline } from '@/Components/layout';
import { Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { CalendarCheck, Clock, FileSpreadsheet, PiggyBank, ShieldCheck } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { EditarParametros, type Faixa } from './_components/EditarParametros';

// Nomes = os de `Modules/Ponto/Config/config.php` (publicado como `config/pontowr2.php`).
// Até 2026-09-28 esta tela lia 13 chaves que o config não tem e exibia "—"/"Não" onde havia
// valor. Toda leitura aqui é `config.<bloco>?.<chave>` DE PROPÓSITO: o UC-CFGIDX-02 extrai
// essas leituras deste arquivo e exige que cada uma chegue no payload do controller.
interface CltConfig {
  tolerancia_minutos_por_marcacao?: number;
  tolerancia_maxima_diaria_minutos?: number;
  interjornada_minima_horas?: number;
  intrajornada_minima_minutos?: number;
  hora_noturna_ficta_segundos?: number;
  adicional_noturno_percentual?: number;
  limite_he_diaria_horas?: number;
  adicional_he_percentual?: number;
  adicional_dsr_percentual?: number;
}

interface BhConfig {
  habilitado?: boolean;
  prazo_compensacao_meses?: number;
  saldo_maximo_horas?: number;
  saldo_minimo_horas?: number;
  multiplicador_credito?: number;
  multiplicador_debito?: number;
  converter_he_em_bh_default?: boolean;
  feriado_vira_folga?: boolean;
  lancar_do_ponto?: boolean;
  vence_no_prazo?: boolean;
}

interface ApuracaoConfig {
  conta_nova?: boolean;
  automatica?: boolean;
}

interface RepConfig {
  tipos_permitidos?: string[];
  nsr_verificar_sequencia?: boolean;
  assinar_marcacoes?: boolean;
  certificado_icp_configurado?: boolean;
}

interface MarcacaoConfig {
  janela_correcao_minutos?: number;
  forcar_append_only?: boolean;
  hash_algoritmo?: string;
  aceita_offline?: boolean;
}

interface AfdConfig {
  encoding?: string;
  max_filesize_mb?: number;
  chunk_size_linhas?: number;
  validar_hash_registros?: boolean;
}

interface EsocialConfig {
  ambiente?: string;
  eventos?: string[];
  tp_amb?: number | string;
}

interface Props {
  /** Loja cuja regra está na tela; null = a da empresa. */
  loja?: number | null;
  lojas?: { id: number; name: string }[];
  editavel?: { pode_editar: boolean; ajustadas: string[]; faixas: Record<string, Faixa> };
  config: {
    clt?: CltConfig;
    banco_horas?: BhConfig;
    apuracao?: ApuracaoConfig;
    aprovacao?: { por_outra_pessoa?: boolean };
    rep?: RepConfig;
    marcacao?: MarcacaoConfig;
    afd?: AfdConfig;
    esocial?: EsocialConfig;
  };
}

// Valor ausente no config: diz isso em palavras (antes saía "— min", que lia como zero minutos).
const NAO_DEFINIDO = 'Não definido';
const simNao = (v?: boolean) => (v === undefined ? NAO_DEFINIDO : v ? 'Sim' : 'Não');
const ou = (v: unknown) => (v === undefined || v === null || v === '' ? NAO_DEFINIDO : String(v));
/** Valor + unidade só quando há valor: `30 min`, `50%`; ausente vira "Não definido" sem unidade solta. */
const comUnidade = (v: unknown, unidade: string, sep = ' ') =>
  v === undefined || v === null || v === '' ? NAO_DEFINIDO : `${String(v)}${sep}${unidade}`;

// Sumário da página (âncoras dos blocos) — chega ao bloco sem rolar a página inteira.
const BLOCOS = [
  { id: 'cfg-clt', label: 'CLT' },
  { id: 'cfg-banco-horas', label: 'Banco de horas' },
  { id: 'cfg-apuracao', label: 'Cálculo do dia' },
  { id: 'cfg-rep', label: 'REPs e imutabilidade' },
  { id: 'cfg-afd', label: 'AFD e eSocial' },
];

// Campos editáveis por bloco (US-PONTO-022). Faixas vêm do servidor (ParametrosDaEmpresa::EDITAVEIS).
const CAMPOS_CLT = [
  { chave: 'clt.tolerancia_minutos_por_marcacao', rotulo: 'Tolerância por marcação', unidade: 'min', artigo: 'Art. 58 §1º' },
  { chave: 'clt.tolerancia_maxima_diaria_minutos', rotulo: 'Tolerância máxima diária', unidade: 'min', artigo: 'Art. 58 §1º' },
  { chave: 'clt.interjornada_minima_horas', rotulo: 'Interjornada mínima', unidade: 'h', artigo: 'Art. 66' },
  { chave: 'clt.intrajornada_minima_minutos', rotulo: 'Intrajornada mínima', unidade: 'min', artigo: 'Art. 71' },
  { chave: 'clt.adicional_noturno_percentual', rotulo: 'Adicional noturno', unidade: '%', artigo: 'Art. 73' },
  { chave: 'clt.limite_he_diaria_horas', rotulo: 'Limite de HE diária', unidade: 'h', artigo: 'Art. 59' },
  { chave: 'clt.adicional_he_percentual', rotulo: 'Adicional de HE', unidade: '%', artigo: 'Art. 7º XVI CF/88' },
  { chave: 'clt.adicional_dsr_percentual', rotulo: 'Adicional DSR', unidade: '%', artigo: 'Lei 605/49' },
];
const CAMPOS_BH = [
  { chave: 'banco_horas.habilitado', rotulo: 'Habilitado' },
  { chave: 'banco_horas.prazo_compensacao_meses', rotulo: 'Prazo de compensação', unidade: 'meses' },
  { chave: 'banco_horas.saldo_maximo_horas', rotulo: 'Saldo máximo', unidade: 'h' },
  { chave: 'banco_horas.saldo_minimo_horas', rotulo: 'Saldo mínimo', unidade: 'h' },
  { chave: 'banco_horas.multiplicador_credito', rotulo: 'Multiplicador crédito', unidade: 'x' },
  { chave: 'banco_horas.multiplicador_debito', rotulo: 'Multiplicador débito', unidade: 'x' },
  { chave: 'banco_horas.converter_he_em_bh_default', rotulo: 'Converter HE em BH automaticamente' },
  { chave: 'banco_horas.lancar_do_ponto', rotulo: 'Lançar no saldo assim que o dia é calculado (pede a conta nova)' },
  { chave: 'banco_horas.vence_no_prazo', rotulo: 'Crédito que passa do prazo sai do saldo e vai para a folha', artigo: 'CLT art. 59' },
  { chave: 'banco_horas.feriado_vira_folga', rotulo: 'Feriado e descanso trabalhados viram folga, sem pagamento em dobro', artigo: 'Súmula 146 TST' },
];
const CAMPOS_APURACAO = [
  { chave: 'apuracao.conta_nova', rotulo: 'Usar a conta nova do dia' },
  { chave: 'apuracao.automatica', rotulo: 'Calcular o dia sozinho (pede a conta nova)' },
  { chave: 'aprovacao.por_outra_pessoa', rotulo: 'Ninguém aprova o próprio ajuste' },
  { chave: 'marcacao.aceita_offline', rotulo: 'Aceitar ponto batido sem internet' },
];
// O que do banco de horas pode mudar por loja (ParametrosDaEmpresa::POR_LOJA).
const POR_LOJA_BH = ['banco_horas.habilitado', 'banco_horas.multiplicador_credito', 'banco_horas.multiplicador_debito', 'banco_horas.converter_he_em_bh_default', 'banco_horas.feriado_vira_folga'];

/** 3150 s → "52min30s" (Art. 73 §1º: a hora noturna é contada como 52 min 30 s). */
function duracaoSegundos(s?: number): string {
  if (s === undefined) return '—';
  const min = Math.floor(s / 60);
  const seg = s % 60;
  return seg ? `${min}min${String(seg).padStart(2, '0')}s` : `${min}min`;
}

export default function ConfiguracoesIndex({ config, editavel, loja, lojas = [] }: Props) {
  const lojaAtual = lojas.find((l) => l.id === loja);
  const pode = !!editavel?.pode_editar;
  const faixas = editavel?.faixas ?? {};
  const ajustada = (chave: string) => (editavel?.ajustadas ?? []).includes(chave);
  return (
    <>
      <div className="mx-auto max-w-6xl p-6 space-y-4">
        {/* ADR 0182 PageHeader canon — Wave Ponto 2026-05-22 */}
        <PontoAreaHeader active="configuracoes" />
        <Inline gap={2} justify="between" wrap>
          {/* CLT e banco de horas são da empresa e editáveis por quem tem permissão ([W] 2026-12-15,
              US-PONTO-022). REP, AFD e eSocial seguem do sistema: o rótulo diz de onde vem e quem altera. */}
          <Inline asChild gap={2} className="text-xs text-muted-foreground">
            <p data-contract="configuracoes-somente-leitura">
              <Badge variant="outline" className="text-[10px]">Da sua empresa</Badge>
              CLT e banco de horas: valores da sua empresa{pode ? '' : ' (quem tem permissão de configurar o Ponto altera)'}.
              REPs, AFD e eSocial vêm do sistema — para alterar, fale com o suporte.
            </p>
          </Inline>
          <Button asChild variant="outline">
            <Link href="/ponto/configuracoes/reps">Gerenciar REPs</Link>
          </Button>
        </Inline>

        {lojas.length > 1 && (
          <Inline gap={2} align="center">
            <Label htmlFor="cfg-loja" className="text-sm">Regra de</Label>
            <Select value={String(loja ?? 0)} onValueChange={(v) => router.get('/ponto/configuracoes', v === '0' ? {} : { loja: v }, { preserveScroll: true })}>
              <SelectTrigger id="cfg-loja" className="w-64"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="0">Toda a empresa</SelectItem>
                {lojas.map((l) => <SelectItem key={l.id} value={String(l.id)}>{l.name}</SelectItem>)}
              </SelectContent>
            </Select>
            {lojaAtual && <span className="text-xs text-muted-foreground">O que esta loja não mudar segue a empresa.</span>}
          </Inline>
        )}

        <Inline asChild gap={2} wrap className="text-xs"><nav aria-label="Blocos da configuração">
          {BLOCOS.map((b) => (
            <a
              key={b.id}
              href={`#${b.id}`}
              className="rounded-md border border-border px-2.5 py-1 text-muted-foreground hover:border-primary hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
              {b.label}
            </a>
          ))}
        </nav></Inline>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <Card className="border-t-4 border-t-info" id="cfg-clt" aria-labelledby="cfg-clt-titulo" data-contract="configuracoes-regras-clt-reforma-trabalhista">
            <CardHeader>
              <CardTitle id="cfg-clt-titulo" className="text-base flex items-center gap-2">
                <Clock size={16} aria-hidden /> CLT — tolerâncias e limites
              </CardTitle>
              <CardDescription className="text-xs">Art. 58, 59, 66, 71, 73 · CF/88 · Lei 605/49</CardDescription>
              {pode && (
                <Inline justify="end">
                  <EditarParametros titulo="CLT — tolerâncias e limites" bloco="clt" loja={lojaAtual} faixas={faixas} valores={config.clt ?? {}} campos={CAMPOS_CLT} />
                </Inline>
              )}
            </CardHeader>
            <CardContent className="text-xs"><dl className="space-y-1.5">
              <Row label="Tolerância por marcação" ajustada={ajustada('clt.tolerancia_minutos_por_marcacao')}>{comUnidade(config.clt?.tolerancia_minutos_por_marcacao, 'min')} <small>(Art. 58 §1º)</small></Row>
              <Row label="Tolerância máxima diária" ajustada={ajustada('clt.tolerancia_maxima_diaria_minutos')}>{comUnidade(config.clt?.tolerancia_maxima_diaria_minutos, 'min')} <small>(Art. 58 §1º)</small></Row>
              <Row label="Interjornada mínima" ajustada={ajustada('clt.interjornada_minima_horas')}>{comUnidade(config.clt?.interjornada_minima_horas, 'h')} <small>(Art. 66)</small></Row>
              <Row label="Intrajornada mínima" ajustada={ajustada('clt.intrajornada_minima_minutos')}>{comUnidade(config.clt?.intrajornada_minima_minutos, 'min')} <small>(Art. 71)</small></Row>
              <Row label="Hora noturna ficta">{duracaoSegundos(config.clt?.hora_noturna_ficta_segundos)} <small>(Art. 73 §1º)</small></Row>
              <Row label="Adicional noturno" ajustada={ajustada('clt.adicional_noturno_percentual')}>{comUnidade(config.clt?.adicional_noturno_percentual, '%', '')} <small>(Art. 73)</small></Row>
              <Row label="Limite de HE diária" ajustada={ajustada('clt.limite_he_diaria_horas')}>{comUnidade(config.clt?.limite_he_diaria_horas, 'h')} <small>(Art. 59)</small></Row>
              <Row label="Adicional de HE" ajustada={ajustada('clt.adicional_he_percentual')}>{comUnidade(config.clt?.adicional_he_percentual, '%', '')} <small>(Art. 7º XVI CF/88)</small></Row>
              <Row label="Adicional DSR" ajustada={ajustada('clt.adicional_dsr_percentual')}>{comUnidade(config.clt?.adicional_dsr_percentual, '%', '')} <small>(Lei 605/49 Art. 9º)</small></Row>
            </dl></CardContent>
          </Card>

          <Card className="border-t-4 border-t-success" id="cfg-banco-horas" aria-labelledby="cfg-banco-horas-titulo" data-contract="configuracoes-banco-de-horas">
            <CardHeader>
              <CardTitle id="cfg-banco-horas-titulo" className="text-base flex items-center gap-2">
                <PiggyBank size={16} aria-hidden /> Banco de Horas
              </CardTitle>
              {pode && (
                <Inline justify="end">
                  <EditarParametros titulo="Banco de horas" bloco="banco_horas" loja={lojaAtual} faixas={faixas} valores={config.banco_horas ?? {}} campos={lojaAtual ? CAMPOS_BH.filter((c) => POR_LOJA_BH.includes(c.chave)) : CAMPOS_BH} />
                </Inline>
              )}
            </CardHeader>
            <CardContent className="text-xs"><dl className="space-y-1.5">
              <Row label="Habilitado" ajustada={ajustada('banco_horas.habilitado')}>{simNao(config.banco_horas?.habilitado)}</Row>
              <Row label="Prazo de compensação" ajustada={ajustada('banco_horas.prazo_compensacao_meses')}>{comUnidade(config.banco_horas?.prazo_compensacao_meses, 'meses')} <small>(Reforma Trabalhista — acordo individual)</small></Row>
              <Row label="Saldo máximo" ajustada={ajustada('banco_horas.saldo_maximo_horas')}>{comUnidade(config.banco_horas?.saldo_maximo_horas, 'h')}</Row>
              <Row label="Saldo mínimo" ajustada={ajustada('banco_horas.saldo_minimo_horas')}>{comUnidade(config.banco_horas?.saldo_minimo_horas, 'h')}</Row>
              <Row label="Multiplicador crédito" ajustada={ajustada('banco_horas.multiplicador_credito')}>{comUnidade(config.banco_horas?.multiplicador_credito, 'x', '')}</Row>
              <Row label="Multiplicador débito" ajustada={ajustada('banco_horas.multiplicador_debito')}>{comUnidade(config.banco_horas?.multiplicador_debito, 'x', '')}</Row>
              <Row label="Converter HE em BH automaticamente" ajustada={ajustada('banco_horas.converter_he_em_bh_default')}>{simNao(config.banco_horas?.converter_he_em_bh_default)}</Row>
              <Row label="Lançar no saldo assim que o dia é calculado" ajustada={ajustada('banco_horas.lancar_do_ponto')}>{simNao(config.banco_horas?.lancar_do_ponto)}</Row>
              <Row label="Crédito vence no prazo e vai para a folha" ajustada={ajustada('banco_horas.vence_no_prazo')}>{simNao(config.banco_horas?.vence_no_prazo)}</Row>
              <Row label="Feriado e descanso trabalhados viram folga" ajustada={ajustada('banco_horas.feriado_vira_folga')}>{simNao(config.banco_horas?.feriado_vira_folga)}</Row>
            </dl></CardContent>
          </Card>

          <Card className="border-t-4 border-t-info" id="cfg-apuracao" aria-labelledby="cfg-apuracao-titulo" data-contract="configuracoes-calculo-do-dia">
            <CardHeader>
              <CardTitle id="cfg-apuracao-titulo" className="text-base">
                <Inline gap={2} align="center"><CalendarCheck size={16} aria-hidden /> Cálculo do dia</Inline>
              </CardTitle>
              <CardDescription className="text-xs">Horas, atraso, falta e extra de cada pessoa</CardDescription>
              {pode && !lojaAtual && (
                <Inline justify="end">
                  <EditarParametros titulo="Cálculo do dia" bloco="apuracao" faixas={faixas} valores={{ ...config.apuracao, ...config.aprovacao, aceita_offline: config.marcacao?.aceita_offline }} campos={CAMPOS_APURACAO} />
                </Inline>
              )}
            </CardHeader>
            <CardContent className="text-xs"><dl className="space-y-1.5">
              <Row label="Conta nova do dia" ajustada={ajustada('apuracao.conta_nova')}>{simNao(config.apuracao?.conta_nova)} <small>(falta, turno da noite, atraso na volta do almoço, sábado, tolerância e 12x36)</small></Row>
              <Row label="Ninguém aprova o próprio ajuste" ajustada={ajustada('aprovacao.por_outra_pessoa')}>{simNao(config.aprovacao?.por_outra_pessoa)}</Row>
              <Row label="Calcular o dia sozinho" ajustada={ajustada('apuracao.automatica')}>{simNao(config.apuracao?.automatica)} <small>(a cada batida, e a falta na madrugada seguinte)</small></Row>
              <Row label="Aceitar ponto batido sem internet" ajustada={ajustada('marcacao.aceita_offline')}>{simNao(config.marcacao?.aceita_offline)} <small>(sobe depois e vai para o gestor conferir)</small></Row>
            </dl></CardContent>
          </Card>

          <Card className="border-t-4 border-t-primary" id="cfg-rep" aria-labelledby="cfg-rep-titulo" data-contract="configuracoes-rep-e-imutabilidade-de-marcacoes">
            <CardHeader>
              <CardTitle id="cfg-rep-titulo" className="text-base flex items-center gap-2">
                <ShieldCheck size={16} aria-hidden /> REPs e Imutabilidade
              </CardTitle>
              <CardDescription className="text-xs">Portaria MTP 671/2021</CardDescription>
            </CardHeader>
            <CardContent className="text-xs"><dl className="space-y-1.5">
              <Row label="Tipos de REP permitidos">
                {(config.rep?.tipos_permitidos ?? []).length
                  ? (config.rep?.tipos_permitidos ?? []).map((t) => (
                      <Badge key={t} variant="outline" className="mr-1 text-[10px]">{t.replace('_', '-')}</Badge>
                    ))
                  : NAO_DEFINIDO}
              </Row>
              <Row label="Verificar sequência NSR">{simNao(config.rep?.nsr_verificar_sequencia)}</Row>
              <Row label="Assinar marcações (ICP-Brasil)">{simNao(config.rep?.assinar_marcacoes)}</Row>
              <Row label="Certificado ICP configurado">
                {config.rep?.certificado_icp_configurado ? (
                  <Badge className="text-[10px]">Sim</Badge>
                ) : (
                  <Badge variant="destructive" className="text-[10px]">Não</Badge>
                )}
              </Row>
              <Row label="Janela de correção">{comUnidade(config.marcacao?.janela_correcao_minutos, 'min')}</Row>
              <Row label="Append-only forçado">{simNao(config.marcacao?.forcar_append_only)}</Row>
              <Row label="Hash"><span className="font-mono">{ou(config.marcacao?.hash_algoritmo)}</span></Row>
            </dl></CardContent>
          </Card>

          <Card className="border-t-4 border-t-warning" id="cfg-afd" aria-labelledby="cfg-afd-titulo" data-contract="configuracoes-afd-importacao-esocial">
            <CardHeader>
              <CardTitle id="cfg-afd-titulo" className="text-base flex items-center gap-2">
                <FileSpreadsheet size={16} aria-hidden /> AFD & eSocial
              </CardTitle>
            </CardHeader>
            <CardContent className="text-xs"><dl className="space-y-1.5">
              <Row label="Encoding"><span className="font-mono">{ou(config.afd?.encoding)}</span></Row>
              <Row label="Tamanho máximo">{comUnidade(config.afd?.max_filesize_mb, 'MB')}</Row>
              <Row label="Chunk de processamento">{comUnidade(config.afd?.chunk_size_linhas, 'linhas')}</Row>
              <Row label="Validar hash de registros">{simNao(config.afd?.validar_hash_registros)}</Row>
              <Row label="Ambiente eSocial"><span className="font-mono">{ou(config.esocial?.ambiente)}</span></Row>
              <Row label="Eventos eSocial">{(config.esocial?.eventos ?? []).join(' · ') || NAO_DEFINIDO} <small>(ainda não enviados ao eSocial)</small></Row>
              <Row label="Código do ambiente (tpAmb)">{ou(config.esocial?.tp_amb)}</Row>
            </dl></CardContent>
          </Card>
        </div>
      </div>
    </>
  );
}

ConfiguracoesIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Configurações · Ponto" breadcrumbItems={[{ label: 'Ponto WR2' }, { label: 'Configurações' }]}>
    {page}
  </AppShellV2>
);

// Par rótulo → valor como lista de definição: o leitor de tela anuncia "Tolerância por marcação, 10 min"
// em vez de dois textos soltos. Os <CardContent> viram <dl> (asChild não existe aqui: o wrapper é div).
function Row({ label, children, ajustada = false }: { label: string; children: React.ReactNode; ajustada?: boolean }) {
  return (
    <div className="grid grid-cols-2 gap-2 py-1 border-b border-border last:border-0">
      <dt className="text-muted-foreground">{label}</dt>
      <dd>
        {children}
        {ajustada && <Badge variant="secondary" className="ml-1 text-[10px]">ajustado pela empresa</Badge>}
      </dd>
    </div>
  );
}
