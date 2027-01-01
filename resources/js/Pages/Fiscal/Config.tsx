// @memcofre
//   tela: /fiscal/config
//   module: Fiscal
//   stories: US-FISCAL-009 (Cert/Cfg sub-página 6 do design KB-9.75)
//   adrs: 0093, 0094, 0101, 0104
//
// Tela UNIFICADA — cert + ambiente + testar + upload no mesmo lugar.
// Forms apontam pros endpoints existentes /nfe-brasil/configuracao/certificado/*
// (NfeBrasil CertificadoController) — zero duplicação de lógica backend.

import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, useForm, usePage } from '@inertiajs/react';
import type { PageProps } from '@inertiajs/core';
import { AlertTriangle, Archive, CheckCircle2, FileText, KeyRound, Loader2, Lock, Mail, PlugZap, Shield, Upload, XCircle } from 'lucide-react';
import { type FormEvent, useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';

import AliquotaDoSimples from './_components/AliquotaDoSimples';
import AliquotasDaDas, { type QuadroDaDas } from './_components/AliquotasDaDas';
import EnvioAoContador from './_components/EnvioAoContador';
import LojasQueEmitem from './_components/LojasQueEmitem';
import type { LojasEmissoras } from './_lib/loja-emissora';
import ServicoDaNfse, { IssDosOutrosServicos, type OutroServico, type Servico } from './_components/ServicoDaNfse';
import DadosDaEmpresa, { type Emitente } from './_components/DadosDaEmpresa';
import FuncoesDaNota, { type FuncoesFiscais } from './_components/FuncoesDaNota';
import NotasDeTeste, { type RoteiroFiscal } from './_components/NotasDeTeste';
import FxShell from './_components/FxShell';
import { situacaoValidade } from './_lib/validade-certificado';
import { avisoErroNfse, serieDpsInicial } from './_lib/nfse-config';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';

import '../../../css/fiscal-cockpit.css';

type ConfigTab = 'cert' | 'series' | 'ambiente' | 'sped';

export interface SerieFiscal {
  modelo: 55 | 65;
  serie: string;
  proximo: number;
  filial: string;
  /** Notas já emitidas nesta série (inclui excluídas). */
  emitidas: number;
}

interface Certificado {
  uuid: string;
  cnpjTitular: string | null;
  cnpjTitularFallback: string | null;
  validoAteIso: string | null;
  validoAteBr: string | null;
  diasRestantes: number | null;
  alerta: 'ok' | 'proximo_vencimento' | 'vencido' | null;
  ativo: boolean;
}

interface Config {
  regime: string;
  autoEmissionEnabled: boolean;
  tributacaoDefault: Record<string, unknown>;
  /** US-NFE-006 / ADR TECH-0002 — estado da contingência SEFAZ deste tenant. */
  contingencia?: Contingencia;
}

interface Contingencia {
  ativa: boolean;
  ativadaEmIso: string | null;
  ativadaEmBr: string | null;
  /** Calculado no SERVIDOR — duração no browser dependeria do relógio do operador. */
  diasAtiva: number | null;
  motivo: string | null;
  /** US-NFE-071 — modo da NF-e em contingência. */
  modo?: ModoContingencia;
  /** SEFAZ Virtual que atende a UF do emitente; null se a UF é desconhecida. */
  svcDaUf?: 'svc-an' | 'svc-rs' | null;
  uf?: string | null;
}

type ModoContingencia = 'epec' | 'svc-an' | 'svc-rs';

const MODOS_CONTINGENCIA: { value: ModoContingencia; rotulo: string; ajuda: string }[] = [
  { value: 'svc-an', rotulo: 'SVC-AN', ajuda: 'transmite na hora pela SEFAZ Virtual do Ambiente Nacional' },
  { value: 'svc-rs', rotulo: 'SVC-RS', ajuda: 'transmite na hora pela SEFAZ Virtual do RS' },
  { value: 'epec', rotulo: 'EPEC', ajuda: 'registra o evento no Ambiente Nacional e guarda a nota até a SEFAZ voltar' },
];

interface Painel {
  cnpjBusiness: string | null;
  razaoSocial: string | null;
  regime: string | null;
  ncmPadrao: string | null;
  serieNfe: string;
  ultimoNumero: number;
  proximoNumero: number;
  cfopDefault: string | null;
  csosnDefault: string | null;
  cstDefault: string | null;
  uf: string | null;
  cidade: string | null;
  ambiente: 1 | 2;
}

interface ConfigProps {
  // DS Onda 3 — aba ativa vem da rota (?tab=), whitelist server-side no ConfigController.
  activeTab?: ConfigTab;
  certificado: Certificado | null;
  config: Config | null;
  painel: Painel;
  // Séries fiscais reais (modelo 55 NF-e + 65 NFC-e) — ConfigController::seriesFiscais.
  series?: SerieFiscal[];
  /** Card "Envio de documentos" — leitura real das flags de deploy (ver ConfigController). */
  envioDocumentos?: EnvioDocumentos;
  /** Funções da nota ligadas pela empresa (FuncoesDoFiscal). */
  funcoes?: FuncoesFiscais;
  /** Alíquotas da DAS por mês; null para quem não é do Simples. */
  aliquotasDaDas?: QuadroDaDas | null;
  emitente?: Emitente | null;
  notasDeTeste?: RoteiroFiscal | null;
  /**
   * Espelho do gate `fiscal.config.ambiente`. Serve pra tela DIZER o motivo do
   * campo travado — quem recusa de verdade é o servidor
   * (`CertificadoController::garantirGateAmbiente`). Ausente = travado, porque o
   * default seguro de um gate é negar.
   */
  podeTrocarAmbiente?: boolean;
  /** Lojas que emitem com CNPJ próprio; só vem na aba do ambiente. */
  lojasEmissoras?: LojasEmissoras | null;
  /** Contador da empresa (playbook Fiscal thread 15c). Null = não cadastrado. */
  contador?: Contador | null;
  /** Ambiente + prestador da NFS-e (nfse_provider_configs). Null = módulo NFSe ausente. */
  nfse?: NfseConfig | null;
}

/** Classificação do serviço padrão no leiaute RTC da NFS-e (US-NFSE-024). */
interface NfseClassificacao {
  lc116: string | null;
  cTribNac: string | null;
  nbs: string | null;
  cst: string | null;
  cClassTrib: string | null;
  cIndOp: string | null;
}

type CampoRtc = 'ctrib_nac_default' | 'nbs_default' | 'ibscbs_cst' | 'ibscbs_cclasstrib' | 'ibscbs_cindop';

/** Tamanhos do XSD oficial v1.01 da NFS-e Nacional; o servidor confere de novo (UC-FCFG-20). */
const CAMPOS_RTC: { campo: CampoRtc; rotulo: string; digitos: number; exemplo: string; ajuda: string }[] = [
  { campo: 'ctrib_nac_default', rotulo: 'cTribNac', digitos: 6, exemplo: '040802', ajuda: 'Tributação nacional: item e subitem da LC 116 mais o desdobro.' },
  { campo: 'nbs_default', rotulo: 'NBS', digitos: 9, exemplo: '123019200', ajuda: 'Nomenclatura Brasileira de Serviços, só os números.' },
  { campo: 'ibscbs_cst', rotulo: 'CST do IBS/CBS', digitos: 3, exemplo: '200', ajuda: 'Situação tributária. 200 = alíquota reduzida.' },
  { campo: 'ibscbs_cclasstrib', rotulo: 'cClassTrib', digitos: 6, exemplo: '200029', ajuda: 'Classificação tributária; começa pelo CST.' },
  { campo: 'ibscbs_cindop', rotulo: 'cIndOp', digitos: 6, exemplo: '030101', ajuda: 'Indicador da operação. Atendimento domiciliar marca 030102 na própria nota.' },
];

/** NFS-e lê `nfse_provider_configs.ambiente` — campo SEPARADO do ambiente SEFAZ da NF-e. */
interface NfseConfig {
  existe: boolean;
  ambiente: 'homologacao' | 'producao';
  municipioIbge: string | null;
  /** "Vitória/ES": o que a pessoa lê no lugar do código. */
  municipioNome?: string | null;
  prestadorCnpj: string | null;
  prestadorIm: string | null;
  serie: string | null;
  cnae: string | null;
  temCertificado: boolean;
  /** pTotTribSN da DPS do ME/EPP, em % ('6.00'). Vazio: a emissão do ME/EPP recusa antes da Sefin. */
  aliquotaSimplesNacional?: string | null;
  /** dd/mm/aaaa em que o contador confirmou; null = provisória, a produção do ME/EPP recusa. */
  aliquotaSimplesConfirmadaEm?: string | null;
  classificacao?: NfseClassificacao;
  servico?: Servico | null;
  /** Em pontos: "5" = 5%. */
  aliquotaIss?: string | null;
  /** Serviços dos produtos que não são o padrão; vazio dentro do Simples e no MEI. */
  outrosServicos?: OutroServico[];
}

/** Cadastro do contador — salvar também cria o papel `Contador#{business}`, se faltar. */
interface Contador {
  nome: string;
  email: string;
  crc: string | null;
  papel: string;
}

/**
 * Estado do envio automático do DANFE. As duas flags governam os listeners
 * `EnviarDanfePorEmail` (55) e `EnviarDanfeNFCePorEmail` (65) e vivem em
 * `Modules/NfeBrasil/Config/config.php` — logo valem por DEPLOY, não por empresa.
 */
interface EnvioDocumentos {
  /** O que de fato acontece ao autorizar (escolha da empresa ou, sem ela, o servidor). */
  nfeAtivo: boolean;
  nfceAtivo: boolean;
  /** Escolha da empresa; null = segue o servidor. */
  nfeEscolha?: boolean | null;
  nfceEscolha?: boolean | null;
  nfePadrao?: boolean;
  nfcePadrao?: boolean;
  /** Sem configuração fiscal (regime) não há onde guardar a escolha. */
  temConfig?: boolean;
}

type EscolhaEnvio = 'padrao' | 'ligado' | 'desligado';
const escolhaDe = (v: boolean | null | undefined): EscolhaEnvio =>
  v === null || v === undefined ? 'padrao' : v ? 'ligado' : 'desligado';

interface FlashProps extends PageProps {
  flash?: { success?: string };
}

type SefazTesteResultado = {
  ok: boolean;
  cstat: string;
  xMotivo: string;
  tempoResposta: number;
  ambiente: number;
  uf: string;
  versao?: string | null;
  error?: string;
};

const REGIME_LABEL: Record<string, string> = {
  simples_nacional: 'Simples Nacional',
  simples: 'Simples Nacional',
  lucro_presumido: 'Lucro Presumido',
  lucro_real: 'Lucro Real',
  mei: 'MEI',
};

function formatCnpj(raw: string | null): string {
  if (!raw) return '—';
  const digits = raw.replace(/\D/g, '').padStart(14, '0').slice(-14);
  return `${digits.slice(0, 2)}.${digits.slice(2, 5)}.${digits.slice(5, 8)}/${digits.slice(8, 12)}-${digits.slice(12)}`;
}

export default function Config({
  activeTab, certificado, config, painel, series = [], envioDocumentos, funcoes, aliquotasDaDas, emitente, notasDeTeste, podeTrocarAmbiente = false, lojasEmissoras,
  contador = null, nfse = null,
}: ConfigProps) {
  // Aba ativa dirigida pela rota (?tab=) — barra canônica navega por href (DS Onda 3).
  const tab = activeTab ?? 'cert';

  // Motivo ÚNICO do travamento — mesma frase do 403 do servidor, pra quem levar o
  // erro ao suporte encontrar o mesmo texto dos dois lados.
  const motivoGate = 'Exige fiscal.config.ambiente';

  const { props: pageProps } = usePage<FlashProps>();
  const flashSuccess = pageProps.flash?.success;

  const certTone: 'ok' | 'warn' | 'bad' = certificado?.diasRestantes == null
    ? 'bad'
    : certificado.diasRestantes <= 7
      ? 'bad'
      : certificado.diasRestantes <= 60
        ? 'warn'
        : 'ok';

  // Upload form (Inertia) → POST /nfe-brasil/configuracao/certificado
  const fileRef = useRef<HTMLInputElement>(null);
  const uploadForm = useForm<{ certificado: File | null; senha: string }>({
    certificado: null,
    senha: '',
  });
  // Confere no navegador o que o servidor também confere (extensão + 100 KB), pra a
  // pessoa saber na hora, ao escolher o arquivo, e não só depois do envio. O conteúdo
  // (senha, X.509, CNPJ) só o servidor prova.
  const escolherCertificado = (arquivo: File | null) => {
    uploadForm.clearErrors('certificado');
    uploadForm.setData('certificado', arquivo);
    if (!arquivo) return;
    if (!/\.(pfx|p12)$/i.test(arquivo.name)) {
      uploadForm.setError('certificado', 'O certificado deve ser .pfx ou .p12.');
    } else if (arquivo.size > 100 * 1024) {
      uploadForm.setError('certificado', 'Certificado muito grande (máx 100 KB — verifique se é um cert A1 e não A3).');
    }
  };
  // Vence HOJE (0) ainda emite; validade que o servidor não leu (null) não é "expirado" — só abaixo
  // de zero é (auditoria Fiscal 2026-12-11, M7 · UC-FCFG-21).
  const validade = situacaoValidade(certificado?.diasRestantes ?? null);
  const certExpirado = certificado != null && validade.expirado;
  const restamCert = validade.restam;

  const submitUpload = (e: FormEvent) => {
    e.preventDefault();
    uploadForm.post('/nfe-brasil/configuracao/certificado', {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => {
        if (fileRef.current) fileRef.current.value = '';
      },
      // Mostra o motivo REAL (arquivo, senha, CNPJ, validade) — o genérico
      // "Verifique o arquivo e a senha" fazia erro de arquivo parecer erro de senha.
      onError: (errs) => toast.error(errs.certificado ?? errs.senha ?? 'Não foi possível enviar o certificado.'),
      onFinish: () => uploadForm.reset('certificado', 'senha'),
    });
  };

  // Ambiente form (Inertia) → POST /nfe-brasil/configuracao/certificado/ambiente
  const ambienteForm = useForm<{ ambiente: 1 | 2; motivo: string; confirmacao: string }>({
    ambiente: painel.ambiente,
    motivo: '',
    confirmacao: '',
  });

  const destinoLabel = ambienteForm.data.ambiente === 1 ? 'PRODUÇÃO' : 'HOMOLOGAÇÃO';
  const trocaPedida = ambienteForm.data.ambiente !== painel.ambiente;

  // ESPELHO da normalização do servidor — `sensitivity: 'base'` ignora caixa E
  // acento. A fricção que importa é ter de ESCREVER a palavra (contra a troca por
  // reflexo), não acertar o cedilha; exigir o acento puniria teclado, não
  // desatenção. Quem decide de verdade é o servidor: isto só habilita o botão.
  const confirmacaoBate =
    ambienteForm.data.confirmacao.trim().localeCompare(destinoLabel, 'pt-BR', { sensitivity: 'base' }) === 0;
  const motivoBate = ambienteForm.data.motivo.trim().length >= 15;
  const cerimoniaOk = trocaPedida && confirmacaoBate && motivoBate;

  const submitAmbiente = (e: FormEvent) => {
    e.preventDefault();
    if (!cerimoniaOk) return;
    ambienteForm.post('/nfe-brasil/configuracao/certificado/ambiente', {
      preserveScroll: true,
      onSuccess: () => {
        ambienteForm.reset('motivo', 'confirmacao');
      },
      // Copy deliberada: a troca que não passou na confirmação NÃO alterou nada.
      // Dizer "falha ao salvar" deixaria dúvida sobre o estado do ambiente.
      onError: () => toast.error('Ambiente NÃO alterado — confira a confirmação e o motivo.'),
    });
  };

  // NFS-e → POST /nfse/configuracao. Mesma cerimônia da NF-e na troca de ambiente
  // (destino digitado + motivo 15+); quem recusa é o NfseConfiguracaoController.
  const nfseForm = useForm({
    ambiente: nfse?.ambiente ?? 'homologacao',
    municipio_codigo_ibge: nfse?.municipioNome ?? nfse?.municipioIbge ?? '',
    prestador_cnpj: nfse?.prestadorCnpj ?? '',
    prestador_im: nfse?.prestadorIm ?? '',
    serie_default: serieDpsInicial(nfse?.serie),
    cnae: nfse?.cnae ?? '',
    aliquota_simples_nacional: nfse?.aliquotaSimplesNacional ?? '',
    aliquota_simples_confirmada: Boolean(nfse?.aliquotaSimplesConfirmadaEm),
    servico: nfse?.servico?.codigo ?? '',
    aliquota_iss: nfse?.aliquotaIss ?? '',
    iss_por_servico: nfse?.outrosServicos ?? [],
    motivo: '',
    confirmacao: '',
  });
  const [servicoNfse, setServicoNfse] = useState<Servico | null>(nfse?.servico ?? null);
  const nfseDestino = nfseForm.data.ambiente === 'producao' ? 'PRODUÇÃO' : 'HOMOLOGAÇÃO';
  const nfseTroca = nfseForm.data.ambiente !== (nfse?.ambiente ?? 'homologacao');
  const nfseCerimoniaOk = !nfseTroca || (
    nfseForm.data.confirmacao.trim().localeCompare(nfseDestino, 'pt-BR', { sensitivity: 'base' }) === 0
    && nfseForm.data.motivo.trim().length >= 15
  );
  // Classificação RTC do serviço padrão (US-NFSE-024) → POST /nfse/configuracao/classificacao.
  const rtcForm = useForm<Record<CampoRtc, string>>({
    ctrib_nac_default: nfse?.classificacao?.cTribNac ?? '',
    nbs_default: nfse?.classificacao?.nbs ?? '',
    ibscbs_cst: nfse?.classificacao?.cst ?? '',
    ibscbs_cclasstrib: nfse?.classificacao?.cClassTrib ?? '',
    ibscbs_cindop: nfse?.classificacao?.cIndOp ?? '',
  });
  const submitRtc = (e: FormEvent) => {
    e.preventDefault();
    rtcForm.post('/nfse/configuracao/classificacao', {
      preserveScroll: true,
      onSuccess: () => toast.success('Classificação da NFS-e salva.', { id: 'Classificação da NFS-e salva.' }),
      onError: () => toast.error('Classificação NÃO salva — confira os campos.'),
    });
  };

  const submitNfse = (e: FormEvent) => {
    e.preventDefault();
    if (!nfseCerimoniaOk) return;
    nfseForm.post('/nfse/configuracao', {
      preserveScroll: true,
      onSuccess: () => {
        toast.success(nfseTroca ? `Ambiente da NFS-e alterado para ${nfseDestino}.` : 'Dados da NFS-e salvos.');
        nfseForm.reset('motivo', 'confirmacao');
      },
      onError: () => toast.error('NFS-e NÃO alterada — confira os campos.'),
    });
  };
  const nfseErro = (campo: keyof typeof nfseForm.data) => nfseForm.errors[campo] && (
    <small style={{ color: 'var(--bad)', display: 'block', fontSize: 11 }}>{nfseForm.errors[campo]}</small>
  );

  // ── US-NFE-006 / ADR TECH-0002 — contingência SEFAZ ────────────────────────
  // A ADR REJEITOU auto-ativação ("pode ativar em falsa-detecção: rede do servidor
  // caiu, não SEFAZ"), então ligar é sempre ato humano — e o motivo é barreira, não
  // campo opcional: o fisco pergunta por que a nota saiu com tpEmis != 1.
  const contingencia = config?.contingencia;
  // US-NFE-071 — o modo começa na SEFAZ Virtual da UF (transmite na hora); sem UF
  // conhecida, EPEC. A recusa de SVC errada para a UF é do servidor.
  const contingenciaForm = useForm<{ motivo: string; modo: ModoContingencia }>({
    motivo: '',
    modo: contingencia?.svcDaUf ?? 'epec',
  });

  // Cadastro do contador (thread 15c) → POST /fiscal/config/contador
  const contadorForm = useForm<{ nome: string; email: string; crc: string }>({
    nome: contador?.nome ?? '',
    email: contador?.email ?? '',
    crc: contador?.crc ?? '',
  });
  const envioForm = useForm<{ nfe: EscolhaEnvio; nfce: EscolhaEnvio }>({
    nfe: escolhaDe(envioDocumentos?.nfeEscolha),
    nfce: escolhaDe(envioDocumentos?.nfceEscolha),
  });
  const salvarEnvio = (e: FormEvent) => {
    e.preventDefault();
    envioForm.post('/fiscal/config/envio', {
      preserveScroll: true,
      onSuccess: () => toast.success('Envio de documentos salvo.', { id: 'Envio de documentos salvo.' }),
      onError: (err) => toast.error(err.nfe || err.nfce || 'Não foi possível salvar o envio.'),
    });
  };

  const salvarContador = (e: FormEvent) => {
    e.preventDefault();
    contadorForm.post('/fiscal/config/contador', {
      preserveScroll: true,
      onSuccess: () => toast.success('Contador salvo.', { id: 'Contador salvo.' }),
      onError: () => toast.error('Não foi possível salvar. Confira nome e e-mail.'),
    });
  };

  const ativarContingencia = (e: FormEvent) => {
    e.preventDefault();
    contingenciaForm.post('/nfe-brasil/contingencia/ativar', {
      preserveScroll: true,
      onSuccess: () => {
        toast.success(contingenciaForm.data.modo === 'epec'
          ? 'Contingência ATIVADA — as próximas notas ficam aguardando transmissão.'
          : 'Contingência ATIVADA — as próximas NF-e vão para a SEFAZ Virtual.');
        contingenciaForm.reset('motivo');
      },
      onError: () => toast.error('Não foi possível ativar. Confira o motivo e o modo.'),
    });
  };

  const desativarContingencia = () => {
    // `router.post` (não o form): o desativar não tem payload a validar.
    contingenciaForm.post('/nfe-brasil/contingencia/desativar', {
      preserveScroll: true,
      // Copy deliberada: desativar diz "as PRÓXIMAS saem normais", NUNCA "as
      // anteriores foram transmitidas" — quem transmite é o RetentarContingenciaJob.
      onSuccess: () => toast.success('Contingência desativada. As notas pendentes seguem na fila de transmissão.'),
      onError: () => toast.error('Não foi possível desativar.'),
    });
  };

  // Testar SEFAZ (fetch local, não Inertia) → POST /nfe-brasil/configuracao/certificado/testar
  const [testando, setTestando] = useState(false);
  const [resultadoTeste, setResultadoTeste] = useState<SefazTesteResultado | null>(null);
  const testarSefaz = async () => {
    setTestando(true);
    setResultadoTeste(null);
    try {
      const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
      const res = await fetch('/nfe-brasil/configuracao/certificado/testar', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      const payload: SefazTesteResultado = await res.json();
      setResultadoTeste(payload);
      if (payload.ok) {
        toast.success(`SEFAZ-${payload.uf} online (cstat ${payload.cstat})`);
      } else {
        toast.error(`SEFAZ retornou cstat ${payload.cstat}: ${payload.xMotivo}`);
      }
    } catch (e) {
      const msg = e instanceof Error ? e.message : 'Erro desconhecido';
      setResultadoTeste({
        ok: false, cstat: '—',
        xMotivo: `Falha de rede: ${msg}`,
        tempoResposta: 0, ambiente: 0, uf: '—',
        error: 'network',
      });
      toast.error('Falha de rede ao chamar endpoint.');
    } finally {
      setTestando(false);
    }
  };

  const crumb = certificado
    ? `Cert A1 ${validade.resumo} · ambiente ${painel.ambiente === 1 ? 'PRODUÇÃO' : 'HOMOLOGAÇÃO'}`
    : `Sem certificado A1 ativo · ambiente ${painel.ambiente === 1 ? 'PRODUÇÃO' : 'HOMOLOGAÇÃO'}`;

  return (
    <>
      <Head title="Fiscal · Certificado & Configuração" />

      <FxShell
        route="fiscal_config"
        title="Certificado e configuração fiscal"
        crumb={crumb}
        env={certificado ? `A1 ${certExpirado ? 'expirado' : 'ativo'} · ${painel.ambiente === 1 ? 'prod' : 'homolog'}` : 'sem cert ativo'}
        envTone={certTone === 'bad' ? 'bad' : certTone === 'warn' ? 'warn' : 'ok'}
        actions={
          certificado ? (
            <Button
              type="button"
              variant="cowork-ghost"
              onClick={testarSefaz}
              disabled={testando}
              title="Pingar SEFAZ (cstat 107 esperado) — não emite NFe"
            >
              {testando ? <Loader2 size={12} className="animate-spin" /> : <PlugZap size={12} />}
              {testando ? 'Testando…' : 'Testar SEFAZ'}
            </Button>
          ) : undefined
        }
      >
        {flashSuccess && (
          <div className="fx-callout" role="status" style={{ background: 'var(--ok-soft)', borderColor: 'var(--ok)' }}>
            <CheckCircle2 size={16} />
            <div>
              <small style={{ color: 'var(--ok)' }}>{flashSuccess}</small>
            </div>
          </div>
        )}

        {resultadoTeste && (
          <div
            role="status"
            aria-live="polite"
            className="fx-callout"
            style={{
              background: resultadoTeste.ok ? 'var(--ok-soft)' : 'var(--bad-soft)',
              borderColor: resultadoTeste.ok ? 'var(--ok)' : 'var(--bad)',
            }}
          >
            {resultadoTeste.ok ? <CheckCircle2 size={16} /> : <XCircle size={16} />}
            <div>
              <b style={{ color: resultadoTeste.ok ? 'var(--ok)' : 'var(--bad)' }}>
                {resultadoTeste.ok
                  ? `SEFAZ-${resultadoTeste.uf} online`
                  : resultadoTeste.uf && resultadoTeste.uf !== '—'
                    ? `Erro consultando SEFAZ-${resultadoTeste.uf}`
                    : 'Erro consultando SEFAZ'}
                {resultadoTeste.cstat && resultadoTeste.cstat !== '—' && ` · cstat ${resultadoTeste.cstat}`}
              </b>
              <small>
                {resultadoTeste.xMotivo}
                {resultadoTeste.tempoResposta > 0 && ` · ${resultadoTeste.tempoResposta}s`}
                {resultadoTeste.versao && ` · ${resultadoTeste.versao}`}
              </small>
            </div>
          </div>
        )}

        {/* DS Onda 3 — barra de abas CANÔNICA (PageHeaderTabs) em faixa própria,
            navegando por rota (?tab=). Padroniza o visual com Clientes/Financeiro/Ponto. */}
        <div className="mb-4" data-contract="fiscal-config-abas">
          <PageHeaderTabs
            ghosts={[
              // Rótulos vindos do protótipo (fiscal-subpages.jsx §abas, data-contract="abas-config").
              // As CHAVES não mudam — `?tab=cert|series|ambiente|sped` são URL pública com
              // whitelist no ConfigController, e renomeá-las quebraria link salvo.
              { key: 'cert',     label: 'Certificado e regime',    href: '/fiscal/config?tab=cert',     icon: 'shield' },
              { key: 'series',   label: 'Séries',                  href: '/fiscal/config?tab=series',   icon: 'file-text', badge: series.length || undefined },
              { key: 'ambiente', label: 'Ambiente e certificado',  href: '/fiscal/config?tab=ambiente', icon: 'settings' },
              { key: 'sped',     label: 'SPED',                    href: '/fiscal/config?tab=sped',     icon: 'archive' },
            ]}
            activeGhostKey={tab}
            maxVisible={6}
          />
        </div>

        {tab === 'cert' && (
        <div data-contract="fiscal-config-cert-regime">
        {/* Cert + Help (2-col grid — port fiscal-page.jsx §12 CertificadoTab) */}
        <div className="fx-cert-grid">
          <section className="fx-cert-card">
            <h3>Certificado digital A1</h3>
            <p className="lead">Guardado com senha no servidor. Vale 12 meses.</p>

            {certificado ? (
              <>
                <div className="fx-cert-head">
                  <span className="fx-cert-ic"><Shield size={20} /></span>
                  <div>
                    <b>
                      {certificado.cnpjTitular
                        ? formatCnpj(certificado.cnpjTitular)
                        : certificado.cnpjTitularFallback
                          ? <>{formatCnpj(certificado.cnpjTitularFallback)} <small style={{ opacity: 0.7 }}>(cadastro da empresa)</small></>
                          : 'CNPJ não informado'}
                    </b>
                    <small>A1 (arquivo .pfx) · senha protegida</small>
                    <small>UUID {certificado.uuid.slice(0, 8)}…</small>
                  </div>
                </div>

                <dl className="fx-cert-validade">
                  <div>
                    <dt>Válido até</dt>
                    <dd>{certificado.validoAteBr ?? '—'}</dd>
                  </div>
                  <div>
                    <dt>Restam</dt>
                    <dd style={{ color: certTone === 'bad' ? 'var(--bad)' : certTone === 'warn' ? 'var(--warn)' : 'var(--ok)' }}>
                      {restamCert}
                    </dd>
                  </div>
                  <div>
                    <dt>Status</dt>
                    <dd style={certExpirado ? { color: 'var(--bad)' } : undefined}>
                      {!certificado.ativo ? 'Inativo' : certExpirado ? 'Expirado — substitua abaixo' : 'Ativo'}
                    </dd>
                  </div>
                </dl>

                <div className={`fx-cert-bar${certTone === 'bad' ? ' crit' : ''}`}>
                  <div style={{ width: `${Math.max(2, Math.min(100, ((certificado.diasRestantes ?? 0) / 365) * 100))}%` }} />
                </div>
              </>
            ) : (
              <div className="fx-empty" style={{ background: 'transparent', border: 'none', padding: 0 }}>
                <b>Nenhum certificado A1 ativo</b>
                <small>Faça upload abaixo pra começar a emitir.</small>
              </div>
            )}
          </section>

          <section className="fx-cert-card">
            <h3>Como funciona o A1</h3>
            <p className="lead">Resumo pra contadora externa.</p>
            <ul className="fx-help-list">
              <li><b>A1 (arquivo):</b> certificado em <code>.pfx</code> + senha. Fica guardado no servidor. Renova a cada 12 meses.</li>
              <li><b>Só A1:</b> o sistema aceita o certificado em arquivo (.pfx). O A3 (token ou cartão) não funciona aqui; peça um A1 à sua certificadora.</li>
              <li><b>Vence em &lt; 30 dias?</b> SEFAZ continua aceitando até a data final, mas a emissão deve ser pausada se renovação atrasar.</li>
              <li><b>Onde fica a senha?</b> criptografada no servidor. Nenhuma tela mostra.</li>
            </ul>
          </section>
        </div>
        {/* Upload .pfx — Inertia useForm → POST /nfe-brasil/configuracao/certificado */}
        <section className="fx-cert-card" style={{ marginBottom: 14 }}>
          <h3>
            <Upload size={14} style={{ verticalAlign: 'text-bottom', marginRight: 6 }} />
            {certificado ? 'Substituir certificado' : 'Upload do certificado A1'}
          </h3>
          <p className="lead">
            {certificado
              ? 'Subir um certificado novo desativa o atual automaticamente (rotação cega).'
              : 'Sobe o .pfx ou .p12 + senha. Valida CNPJ, criptografa em disco e habilita emissão NF-e/NFC-e.'}
          </p>
          {/* Mesmo gate da troca de ambiente: substituir o certificado para a emissão
              da empresa inteira. O motivo é dito aqui porque o campo abaixo está travado. */}
          {!podeTrocarAmbiente && (
            <p style={{ fontSize: 13, marginTop: 8, color: 'var(--bad)' }}>
              <Lock className="h-3.5 w-3.5 mr-1 inline align-text-bottom" />
              Travado — {motivoGate}. A mesma permissão que governa a troca de ambiente,
              porque substituir o certificado também para a emissão da empresa inteira.
            </p>
          )}
          <form onSubmit={submitUpload} style={{ marginTop: 12 }}>
            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12, marginBottom: 12 }}>
              <div>
                <label htmlFor="certificado-file" style={{ display: 'block', fontSize: 11, fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--fx-text-mute)', marginBottom: 6 }}>
                  Arquivo .pfx / .p12 *
                </label>
                <Input
                  id="certificado-file"
                  ref={fileRef}
                  type="file"
                  accept=".pfx,.p12"
                  disabled={!podeTrocarAmbiente}
                  title={podeTrocarAmbiente ? undefined : motivoGate}
                  onChange={(e) => escolherCertificado(e.target.files?.[0] ?? null)}
                  aria-invalid={uploadForm.errors.certificado ? true : undefined}
                  aria-describedby={uploadForm.errors.certificado ? 'certificado-file-ajuda certificado-file-erro' : 'certificado-file-ajuda'}
                />
                <small id="certificado-file-ajuda" style={{ color: 'var(--fx-text-mute)', fontSize: 11 }}>Máximo 100 KB. A3 (token) não é suportado.</small>
                {uploadForm.errors.certificado && (
                  <small id="certificado-file-erro" role="alert" style={{ color: 'var(--bad)', display: 'block', fontSize: 11 }}>{uploadForm.errors.certificado}</small>
                )}
              </div>
              <div>
                <label htmlFor="certificado-senha" style={{ display: 'block', fontSize: 11, fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--fx-text-mute)', marginBottom: 6 }}>
                  <KeyRound size={11} style={{ verticalAlign: 'text-bottom', marginRight: 4 }} />
                  Senha do certificado *
                </label>
                <Input
                  id="certificado-senha"
                  type="password"
                  disabled={!podeTrocarAmbiente}
                  title={podeTrocarAmbiente ? undefined : motivoGate}
                  value={uploadForm.data.senha}
                  onChange={(e) => uploadForm.setData('senha', e.target.value)}
                  autoComplete="off"
                  maxLength={80}
                  aria-invalid={uploadForm.errors.senha ? true : undefined}
                  aria-describedby={uploadForm.errors.senha ? 'certificado-senha-ajuda certificado-senha-erro' : 'certificado-senha-ajuda'}
                />
                <small id="certificado-senha-ajuda" style={{ color: 'var(--fx-text-mute)', fontSize: 11 }}>Guardada criptografada · nunca aparece em log.</small>
                {uploadForm.errors.senha && (
                  <small id="certificado-senha-erro" role="alert" style={{ color: 'var(--bad)', display: 'block', fontSize: 11 }}>{uploadForm.errors.senha}</small>
                )}
              </div>
            </div>
            <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
              <Button
                type="submit"
                variant="cowork-primary"
                title={podeTrocarAmbiente ? undefined : motivoGate}
                disabled={!podeTrocarAmbiente || uploadForm.processing || !uploadForm.data.certificado || !uploadForm.data.senha || !!uploadForm.errors.certificado}
              >
                {uploadForm.processing
                  ? 'Enviando…'
                  : certificado
                    ? 'Substituir certificado'
                    : 'Enviar certificado'}
              </Button>
            </div>
          </form>
        </section>

        {/* Identificação + Numeração (info read-only consolidada do painel fiscal) */}
        <section className="fx-cert-card" style={{ marginBottom: 14 }}>
          <h3>Identificação fiscal &amp; numeração</h3>
          <dl className="fx-kv" style={{ gridTemplateColumns: '140px 1fr 140px 1fr' }}>
            <dt>CNPJ da empresa</dt>
            <dd className="fx-mono">{formatCnpj(painel.cnpjBusiness)}</dd>
            <dt>Razão social</dt>
            <dd>{painel.razaoSocial ?? '—'}</dd>
            <dt>Regime</dt>
            <dd>{painel.regime ? (REGIME_LABEL[painel.regime] ?? painel.regime) : (config ? (REGIME_LABEL[config.regime] ?? config.regime) : '—')}</dd>
            <dt>Localização</dt>
            <dd>{painel.cidade && painel.uf ? `${painel.cidade} / ${painel.uf}` : (painel.uf ?? '—')}</dd>
            <dt>NCM padrão</dt>
            <dd className="fx-mono">{painel.ncmPadrao ?? '—'}</dd>
            <dt>CFOP / CSOSN</dt>
            <dd className="fx-mono">{painel.cfopDefault ?? '—'} / {painel.csosnDefault ?? painel.cstDefault ?? '—'}</dd>
            <dt>Série NFe</dt>
            <dd className="fx-mono">{painel.serieNfe}</dd>
            <dt>Próximo número</dt>
            <dd className="fx-mono">{painel.proximoNumero}</dd>
            <dt>Emissão auto</dt>
            <dd>{config?.autoEmissionEnabled ? '✅ Habilitada' : <><Lock className="h-3.5 w-3.5 mr-1 inline align-text-bottom" />Manual</>}</dd>
            <dt>Tributação padrão</dt>
            <dd>
              {config && Object.keys(config.tributacaoDefault).length > 0
                ? 'Definida'
                : <small>não definida</small>}
            </dd>
          </dl>
          <small style={{ display: 'block', marginTop: 12, color: 'var(--fx-text-mute)' }}>
            As regras por NCM, CFOP e CSOSN ficam em{' '}
            <a href="/nfe-brasil/tributacao" className="fx-link">Tributação</a>.
          </small>
        </section>
        {/* Envio de documentos — 4º card da região `cert-regime` do protótipo
            (fiscal-subpages.jsx §"Envio de documentos"). Read-only, como lá.
            PROCEDÊNCIA: as duas chaves abaixo são LEITURA REAL das flags que
            governam os listeners do DANFE. O protótipo serve `contador@example.com.br`
            de mock; até 2026-10-07 não havia campo e a linha declarava a ausência.
            Desde a thread 15c a linha é o cadastro real (`nfe_contadores`). */}
        <section className="fx-cert-card" style={{ marginBottom: 14 }}>
          <h3>
            <Mail size={14} style={{ verticalAlign: 'text-bottom', marginRight: 6 }} />
            Envio de documentos
          </h3>
          <p className="lead">Quem recebe o DANFE e o XML quando a nota é autorizada.</p>
          <dl className="fx-kv" style={{ gridTemplateColumns: '220px 1fr' }}>
            <dt>Contador</dt>
            <dd>
              <form onSubmit={salvarContador} style={{ display: 'grid', gap: 8, maxWidth: 420 }}>
                <Input
                  aria-label="Nome do contador"
                  placeholder="Nome"
                  value={contadorForm.data.nome}
                  onChange={(e) => contadorForm.setData('nome', e.target.value)}
                  required
                />
                <Input
                  type="email"
                  aria-label="E-mail do contador"
                  placeholder="E-mail"
                  value={contadorForm.data.email}
                  onChange={(e) => contadorForm.setData('email', e.target.value)}
                  required
                />
                <Input
                  aria-label="CRC do contador"
                  placeholder="CRC (opcional)"
                  value={contadorForm.data.crc}
                  onChange={(e) => contadorForm.setData('crc', e.target.value)}
                />
                {(contadorForm.errors.nome || contadorForm.errors.email || contadorForm.errors.crc) && (
                  <small role="alert" style={{ color: 'var(--bad)' }}>
                    {contadorForm.errors.nome || contadorForm.errors.email || contadorForm.errors.crc}
                  </small>
                )}
                <div>
                  <Button type="submit" variant="cowork-primary" disabled={contadorForm.processing}>
                    {contador ? 'Salvar contador' : 'Cadastrar contador'}
                  </Button>
                </div>
                <small style={{ color: 'var(--fx-text-mute)' }}>
                  {contador
                    ? <>Quem quiser ter usuário recebe o papel <b>{contador.papel}</b>: tributação, aceite, cockpit fiscal e SPED, sem vendas nem financeiro.</>
                    : 'Ainda não cadastrado. Ao salvar, o papel "Contador" passa a existir para dar a ele, se ele quiser ter usuário.'}
                </small>
              </form>
            </dd>
            {contador && (
              <>
                <dt>Aprovação dos impostos</dt>
                <dd><EnvioAoContador contador={contador} /></dd>
              </>
            )}
            <dt>Envio automático ao autorizar</dt>
            <dd>
              {envioDocumentos ? (
                <form onSubmit={salvarEnvio} style={{ display: 'grid', gap: 10, maxWidth: 520 }} data-contract="fiscal-config-envio">
                  {([
                    { key: 'nfe', rotulo: 'NF-e (55)', ativo: envioDocumentos.nfeAtivo, padrao: envioDocumentos.nfePadrao },
                    { key: 'nfce', rotulo: 'NFC-e (65)', ativo: envioDocumentos.nfceAtivo, padrao: envioDocumentos.nfcePadrao },
                  ] as const).map((m) => (
                    <div key={m.key}>
                      <div style={{ fontSize: 13, marginBottom: 4 }}>
                        {m.rotulo}:{' '}
                        <b style={{ color: m.ativo ? 'var(--ok)' : 'var(--fx-text-mute)' }}>
                          {m.ativo ? 'Ativo' : 'Desligado'}
                        </b>
                      </div>
                      <RadioGroup
                        value={envioForm.data[m.key]}
                        onValueChange={(v) => envioForm.setData(m.key, v as EscolhaEnvio)}
                        disabled={!envioDocumentos.temConfig}
                        aria-label={`Envio automático da ${m.rotulo}`}
                        style={{ display: 'flex', gap: 16, flexWrap: 'wrap' }}
                      >
                        {([
                          ['padrao', `Padrão do servidor (${m.padrao ? 'ligado' : 'desligado'})`],
                          ['ligado', 'Ligado'],
                          ['desligado', 'Desligado'],
                        ] as const).map(([v, label]) => (
                          <label key={v} htmlFor={`envio-${m.key}-${v}`} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, cursor: 'pointer', fontSize: 13 }}>
                            <RadioGroupItem id={`envio-${m.key}-${v}`} value={v} />
                            {label}
                          </label>
                        ))}
                      </RadioGroup>
                    </div>
                  ))}
                  {envioDocumentos.temConfig ? (
                    <div>
                      <Button type="submit" variant="cowork-primary" disabled={envioForm.processing || !envioForm.isDirty}>
                        Salvar envio
                      </Button>
                    </div>
                  ) : (
                    <small style={{ color: 'var(--fx-text-mute)' }}>
                      Configure o regime fiscal da empresa para escolher o envio. Até lá vale o padrão do servidor.
                    </small>
                  )}
                </form>
              ) : '—'}
            </dd>
            <dt>Cópia pro cliente</dt>
            <dd>
              O destinatário é o e-mail do cliente da própria nota — NF-e pela fatura,
              NFC-e pela venda. Cliente sem e-mail no cadastro: o envio é registrado no
              log e pulado, sem afetar a nota, que já está autorizada.
            </dd>
          </dl>
          <small style={{ display: 'block', marginTop: 12, color: 'var(--fx-text-mute)' }}>
            Cada empresa escolhe o seu envio. "Padrão do servidor" segue o que
            vale para todas as empresas deste servidor.
          </small>
        </section>
        {emitente && <DadosDaEmpresa emitente={emitente} />}
        {funcoes && <FuncoesDaNota funcoes={funcoes} />}
        {aliquotasDaDas && <AliquotasDaDas quadro={aliquotasDaDas} />}
        </div>
        )}

        {tab === 'ambiente' && (
        <>
        {notasDeTeste && <NotasDeTeste roteiro={notasDeTeste} />}
        {/* Estado da permissão DITO EM TEXTO — nunca um botão cinza sem motivo.
            Espelha `data-contract="gate-ambiente"` do protótipo. */}
        <div
          className="fx-callout"
          role="status"
          data-contract="fiscal-config-gate-ambiente"
          data-ok={podeTrocarAmbiente ? 'true' : 'false'}
          style={{
            marginBottom: 14,
            background: podeTrocarAmbiente ? 'var(--ok-soft)' : 'var(--bad-soft)',
            borderColor: podeTrocarAmbiente ? 'var(--ok)' : 'var(--bad)',
          }}
        >
          {podeTrocarAmbiente ? <CheckCircle2 size={16} /> : <Lock className="h-4 w-4" />}
          <div>
            <b style={{ color: podeTrocarAmbiente ? 'var(--ok)' : 'var(--bad)' }}>
              {podeTrocarAmbiente
                ? 'Permissão concedida — você pode trocar o ambiente e substituir o certificado'
                : 'Permissão ausente — os dois campos desta aba estão travados'}
            </b>
            <small>
              {podeTrocarAmbiente
                ? 'Toda troca vira evento de auditoria com autor e horário.'
                : `${motivoGate}. É um gate próprio, separado de fiscal.config.edit: quem edita configuração não troca o ambiente de emissão. Peça a concessão a quem administra os papéis.`}
            </small>
          </div>
        </div>

        {/* Ambiente SEFAZ — radio + submit */}
        <section className="fx-cert-card" style={{ marginBottom: 14 }}>
          <h3>Ambiente SEFAZ</h3>
          <p className="lead">
            <b>Homologação</b> = teste, NF-e gerada não tem valor fiscal.{' '}
            <b>Produção</b> = valor fiscal real, vai pra contabilidade.
          </p>
          <form onSubmit={submitAmbiente} style={{ marginTop: 12 }}>
            <RadioGroup
              value={String(ambienteForm.data.ambiente)}
              onValueChange={(v) => ambienteForm.setData('ambiente', Number(v) as 1 | 2)}
              disabled={!podeTrocarAmbiente}
              title={podeTrocarAmbiente ? undefined : motivoGate}
              style={{ display: 'flex', gap: 16, alignItems: 'center', marginBottom: 12 }}
            >
              {/* htmlFor → clicar no label inteiro ativa o RadioGroupItem (botão labelable) */}
              <label htmlFor="ambiente-2" style={{ display: 'inline-flex', alignItems: 'center', gap: 6, cursor: 'pointer', fontSize: 13 }}>
                <RadioGroupItem id="ambiente-2" value="2" />
                <b>Homologação</b>
                <small style={{ color: 'var(--fx-text-mute)' }}>(teste)</small>
              </label>
              <label htmlFor="ambiente-1" style={{ display: 'inline-flex', alignItems: 'center', gap: 6, cursor: 'pointer', fontSize: 13 }}>
                <RadioGroupItem id="ambiente-1" value="1" />
                <b>Produção</b>
                <small style={{ color: 'var(--warn)' }}>(valor fiscal real)</small>
              </label>
            </RadioGroup>

            {/* Cerimônia da troca — só aparece quando há TROCA de verdade.
                Duas provas independentes, porque confirmação de uma palavra
                genérica ("sim", "ok") não segura uma ação que muda o valor fiscal
                de toda nota emitida depois dela. */}
            {podeTrocarAmbiente && trocaPedida && (
              <div data-contract="fiscal-config-troca-ambiente" style={{ marginBottom: 12 }}>
                <div
                  className="fx-callout"
                  role="alert"
                  style={{ marginBottom: 12, background: 'var(--warn-soft, var(--bad-soft))', borderColor: 'var(--warn)' }}
                >
                  <AlertTriangle size={16} />
                  <div>
                    <b style={{ color: 'var(--warn)' }}>
                      Você está trocando o ambiente para {destinoLabel}
                    </b>
                    <small>
                      {ambienteForm.data.ambiente === 1
                        ? 'A partir daqui as notas passam a ter valor fiscal real e vão pra contabilidade.'
                        : 'A partir daqui as notas emitidas NÃO têm valor fiscal. Emitir dias em homologação sem perceber é o acidente que esta confirmação existe pra evitar.'}
                    </small>
                  </div>
                </div>

                <label htmlFor="ambiente-confirmacao" style={{ display: 'block', fontSize: 13, marginBottom: 6 }}>
                  Digite <code className="fx-mono">{destinoLabel}</code> para confirmar
                </label>
                <Input
                  id="ambiente-confirmacao"
                  value={ambienteForm.data.confirmacao}
                  onChange={(e) => ambienteForm.setData('confirmacao', e.target.value)}
                  placeholder={destinoLabel}
                  autoComplete="off"
                  maxLength={40}
                />
                {ambienteForm.errors.confirmacao && (
                  <small style={{ color: 'var(--bad)', display: 'block' }}>{ambienteForm.errors.confirmacao}</small>
                )}

                <label htmlFor="ambiente-motivo" style={{ display: 'block', fontSize: 13, marginTop: 10, marginBottom: 6 }}>
                  Motivo <span style={{ color: 'var(--fx-text-mute)' }}>(fica na auditoria, com seu nome e o horário)</span>
                </label>
                <Input
                  id="ambiente-motivo"
                  value={ambienteForm.data.motivo}
                  onChange={(e) => ambienteForm.setData('motivo', e.target.value)}
                  placeholder="ex: fim dos testes de homologação — liberado pelo contador em 04/09"
                  maxLength={255}
                />
                <small style={{ color: motivoBate ? 'var(--fx-text-mute)' : 'var(--warn)' }}>
                  Mínimo 15 caracteres — {ambienteForm.data.motivo.trim().length} até agora.
                </small>
                {ambienteForm.errors.motivo && (
                  <small style={{ color: 'var(--bad)', display: 'block' }}>{ambienteForm.errors.motivo}</small>
                )}
              </div>
            )}

            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
              <small style={{ color: 'var(--fx-text-mute)' }}>
                Atual: <code className="fx-mono">{painel.ambiente === 1 ? 'PRODUÇÃO' : 'HOMOLOGAÇÃO'}</code>
              </small>
              <Button
                type="submit"
                variant="cowork-ghost"
                title={
                  !podeTrocarAmbiente ? motivoGate
                    : !trocaPedida ? 'Selecione um ambiente diferente do atual'
                      : !confirmacaoBate ? `Digite ${destinoLabel} no campo de confirmação`
                        : !motivoBate ? 'Escreva um motivo de 15+ caracteres'
                          : undefined
                }
                disabled={!podeTrocarAmbiente || ambienteForm.processing || !cerimoniaOk}
              >
                {ambienteForm.processing ? 'Salvando…' : 'Salvar ambiente'}
              </Button>
            </div>
            {ambienteForm.errors.ambiente && (
              <small style={{ color: 'var(--bad)' }}>{ambienteForm.errors.ambiente}</small>
            )}
          </form>
        </section>

        {lojasEmissoras && <LojasQueEmitem dados={lojasEmissoras} podeMudar={podeTrocarAmbiente} />}

        {/* NFS-e — ambiente e prestador (nfse_provider_configs). O certificado é o
            mesmo A1 da NF-e, enviado acima: não há upload próprio. */}
        {nfse && (
        <section id="nfse" className="fx-cert-card" style={{ marginBottom: 14, scrollMarginTop: 80 }} data-contract="fiscal-config-nfse">
          <h3>NFS-e — ambiente e prestador</h3>
          <p className="lead">
            A NFS-e tem ambiente <b>próprio</b>, separado do SEFAZ acima. Usa o mesmo certificado A1.
            {!nfse.existe && <> Ainda não configurada: a emissão de NFS-e recusa até salvar aqui.</>}
            {nfse.existe && !nfse.temCertificado && <> Sem certificado vinculado: envie o A1 acima e salve de novo.</>}
          </p>
          <form onSubmit={submitNfse} style={{ marginTop: 12 }}>
            {avisoErroNfse(nfseForm.errors) && (
              <div role="alert" data-contract="fiscal-config-nfse-erro" style={{ color: 'var(--bad)', fontSize: 12, fontWeight: 600, marginBottom: 10 }}>
                {avisoErroNfse(nfseForm.errors)}
              </div>
            )}
            <RadioGroup
              value={nfseForm.data.ambiente}
              onValueChange={(v) => nfseForm.setData('ambiente', v as 'homologacao' | 'producao')}
              disabled={!podeTrocarAmbiente}
              title={podeTrocarAmbiente ? undefined : motivoGate}
              style={{ display: 'flex', gap: 16, alignItems: 'center', marginBottom: 12 }}
            >
              <label htmlFor="nfse-amb-h" style={{ display: 'inline-flex', alignItems: 'center', gap: 6, cursor: 'pointer', fontSize: 13 }}>
                <RadioGroupItem id="nfse-amb-h" value="homologacao" />
                <b>Homologação</b>
                <small style={{ color: 'var(--fx-text-mute)' }}>(teste)</small>
              </label>
              <label htmlFor="nfse-amb-p" style={{ display: 'inline-flex', alignItems: 'center', gap: 6, cursor: 'pointer', fontSize: 13 }}>
                <RadioGroupItem id="nfse-amb-p" value="producao" />
                <b>Produção</b>
                <small style={{ color: 'var(--warn)' }}>(valor fiscal real)</small>
              </label>
            </RadioGroup>
            <ServicoDaNfse
              servico={servicoNfse}
              iss={nfseForm.data.aliquota_iss}
              onServico={(s) => { setServicoNfse(s); nfseForm.setData('servico', s.codigo); }}
              onIss={(v) => nfseForm.setData('aliquota_iss', v)}
              erroServico={nfseForm.errors.servico}
              erroIss={nfseForm.errors.aliquota_iss}
            />
            <IssDosOutrosServicos
              servicos={nfseForm.data.iss_por_servico}
              onIss={(codigo, v) => nfseForm.setData('iss_por_servico', nfseForm.data.iss_por_servico.map((s) => (s.codigo === codigo ? { ...s, aliquota: v } : s)))}
              erros={nfseForm.errors as Record<string, string | undefined>}
            />
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 12, marginBottom: 12 }}>
              <div>
                <label htmlFor="nfse-municipio" style={{ display: 'block', fontSize: 11, fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--fx-text-mute)', marginBottom: 6 }}>Cidade da empresa *</label>
                <Input id="nfse-municipio" value={nfseForm.data.municipio_codigo_ibge} onChange={(e) => nfseForm.setData('municipio_codigo_ibge', e.target.value)} placeholder="Ex.: Vitória/ES" maxLength={80} />
                {nfseErro('municipio_codigo_ibge')}
              </div>
              <div>
                <label htmlFor="nfse-cnpj" style={{ display: 'block', fontSize: 11, fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--fx-text-mute)', marginBottom: 6 }}>CNPJ do prestador</label>
                <Input id="nfse-cnpj" value={nfseForm.data.prestador_cnpj} onChange={(e) => nfseForm.setData('prestador_cnpj', e.target.value)} maxLength={18} />
                {nfseErro('prestador_cnpj')}
              </div>
              <div>
                <label htmlFor="nfse-im" style={{ display: 'block', fontSize: 11, fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--fx-text-mute)', marginBottom: 6 }}>Inscrição municipal</label>
                <Input id="nfse-im" value={nfseForm.data.prestador_im} onChange={(e) => nfseForm.setData('prestador_im', e.target.value)} maxLength={20} />
                {nfseErro('prestador_im')}
              </div>
              <div>
                <label htmlFor="nfse-serie" style={{ display: 'block', fontSize: 11, fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--fx-text-mute)', marginBottom: 6 }}>Série da DPS</label>
                <Input id="nfse-serie" value={nfseForm.data.serie_default} onChange={(e) => nfseForm.setData('serie_default', e.target.value)} inputMode="numeric" maxLength={5} />
                {nfseErro('serie_default')}
              </div>
              <div>
                <label htmlFor="nfse-cnae" style={{ display: 'block', fontSize: 11, fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--fx-text-mute)', marginBottom: 6 }}>CNAE</label>
                <Input id="nfse-cnae" value={nfseForm.data.cnae} onChange={(e) => nfseForm.setData('cnae', e.target.value)} maxLength={10} />
                {nfseErro('cnae')}
              </div>
              <AliquotaDoSimples
                valor={nfseForm.data.aliquota_simples_nacional}
                confirmada={nfseForm.data.aliquota_simples_confirmada}
                confirmadaEm={nfseForm.data.aliquota_simples_nacional === nfse.aliquotaSimplesNacional ? nfse.aliquotaSimplesConfirmadaEm ?? null : null}
                onChange={(valor, confirmada) => nfseForm.setData((d) => ({ ...d, aliquota_simples_nacional: valor, aliquota_simples_confirmada: confirmada }))}
                erroValor={nfseForm.errors.aliquota_simples_nacional}
                erroConfirmada={nfseForm.errors.aliquota_simples_confirmada}
              />
            </div>
            {podeTrocarAmbiente && nfseTroca && (
              <div data-contract="fiscal-config-nfse-troca" style={{ marginBottom: 12 }}>
                <div className="fx-callout" role="alert" style={{ marginBottom: 12, background: 'var(--warn-soft, var(--bad-soft))', borderColor: 'var(--warn)' }}>
                  <AlertTriangle size={16} />
                  <div>
                    <b style={{ color: 'var(--warn)' }}>Você está trocando o ambiente da NFS-e para {nfseDestino}</b>
                    <small>Digite o destino e o motivo. A troca vira evento de auditoria.</small>
                  </div>
                </div>
                <label htmlFor="nfse-confirmacao" style={{ display: 'block', fontSize: 13, marginBottom: 6 }}>
                  Digite <code className="fx-mono">{nfseDestino}</code> para confirmar
                </label>
                <Input id="nfse-confirmacao" value={nfseForm.data.confirmacao} onChange={(e) => nfseForm.setData('confirmacao', e.target.value)} placeholder={nfseDestino} autoComplete="off" maxLength={40} />
                {nfseErro('confirmacao')}
                <label htmlFor="nfse-motivo" style={{ display: 'block', fontSize: 13, marginTop: 10, marginBottom: 6 }}>
                  Motivo <span style={{ color: 'var(--fx-text-mute)' }}>(mínimo 15 caracteres, fica na auditoria)</span>
                </label>
                <Input id="nfse-motivo" value={nfseForm.data.motivo} onChange={(e) => nfseForm.setData('motivo', e.target.value)} maxLength={255} />
                {nfseErro('motivo')}
              </div>
            )}
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
              <small style={{ color: 'var(--fx-text-mute)' }}>
                Atual: <code className="fx-mono">{nfse.ambiente === 'producao' ? 'PRODUÇÃO' : 'HOMOLOGAÇÃO'}</code>
              </small>
              <Button
                type="submit"
                variant="cowork-ghost"
                title={nfseCerimoniaOk ? undefined : `Digite ${nfseDestino} e um motivo de 15+ caracteres`}
                disabled={nfseForm.processing || !nfseCerimoniaOk}
              >
                {nfseForm.processing ? 'Salvando…' : 'Salvar NFS-e'}
              </Button>
            </div>
            {nfseErro('ambiente')}
          </form>
        </section>
        )}

        {/* NFS-e — classificação do serviço padrão no leiaute RTC (US-NFSE-024). */}
        {nfse?.existe && (
        <section className="fx-cert-card" style={{ marginBottom: 14 }} data-contract="fiscal-config-nfse-rtc">
          <h3>NFS-e — classificação do serviço (reforma tributária)</h3>
          <p className="lead">
            Códigos do leiaute RTC da NFS-e Nacional para o serviço padrão
            {nfse.classificacao?.lc116 ? <> (LC 116 item <code className="fx-mono">{nfse.classificacao.lc116}</code>)</> : null}.
            Valem na nota desse serviço. O grupo do IBS e da CBS vai na nota do regime normal; no Simples, a partir de março de 2027, ou de janeiro para quem paga por fora. MEI não leva.
          </p>
          <form onSubmit={submitRtc} style={{ marginTop: 12 }}>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 12, marginBottom: 12 }}>
              {CAMPOS_RTC.map((c) => (
                <div key={c.campo}>
                  <label htmlFor={`nfse-rtc-${c.campo}`} style={{ display: 'block', fontSize: 11, fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--fx-text-mute)', marginBottom: 6 }}>{c.rotulo} ({c.digitos} dígitos)</label>
                  <Input id={`nfse-rtc-${c.campo}`} value={rtcForm.data[c.campo]} onChange={(e) => rtcForm.setData(c.campo, e.target.value.replace(/\D/g, ''))} inputMode="numeric" maxLength={c.digitos} placeholder={c.exemplo} />
                  <small style={{ display: 'block', fontSize: 11, color: 'var(--fx-text-mute)', marginTop: 4 }}>{c.ajuda}</small>
                  {rtcForm.errors[c.campo] && <small style={{ color: 'var(--bad)', display: 'block', fontSize: 11 }}>{rtcForm.errors[c.campo]}</small>}
                </div>
              ))}
            </div>
            <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
              <Button type="submit" variant="cowork-ghost" disabled={rtcForm.processing}>
                {rtcForm.processing ? 'Salvando…' : 'Salvar classificação'}
              </Button>
            </div>
          </form>
        </section>
        )}

        {/* ── Contingência SEFAZ (US-NFE-006 / ADR TECH-0002) ────────────────
            Mora junto de "Ambiente" porque é a mesma pergunta do operador: para
            ONDE a nota vai agora. Ligar é sempre ato humano — a ADR rejeitou
            auto-ativação. */}
        <section className="fx-cert-card" style={{ marginBottom: 14 }}>
          <h3>Contingência SEFAZ</h3>

          {contingencia?.ativa ? (
            <>
              {/* Aviso de DURAÇÃO — é a mitigação que a ADR pede para o risco
                  "tenant esquece ligado". Sem os dias, o aviso não envelhece. */}
              <p className="lead" style={{ color: 'var(--warn)' }}>
                <b>ATIVA</b>
                {typeof contingencia.diasAtiva === 'number' && (
                  <> há <b>{contingencia.diasAtiva === 0 ? 'menos de 1 dia' : `${contingencia.diasAtiva} dia(s)`}</b></>
                )}
                {contingencia.ativadaEmBr && <> (desde {contingencia.ativadaEmBr})</>}, modo{' '}
                <b>{MODOS_CONTINGENCIA.find((m) => m.value === (contingencia.modo ?? 'epec'))?.rotulo}</b>.
                {' '}
                {contingencia.modo === 'svc-an' || contingencia.modo === 'svc-rs' ? (
                  <>As NF-e emitidas agora <b>vão na hora para a SEFAZ Virtual</b>; as NFC-e ficam aguardando a SEFAZ voltar.</>
                ) : (
                  <>As notas emitidas agora <b>não são transmitidas na hora</b> — ficam aguardando a SEFAZ voltar.</>
                )}
              </p>

              {contingencia.motivo && (
                <p style={{ fontSize: 13, marginTop: 8 }}>
                  <span style={{ color: 'var(--fx-text-mute)' }}>Motivo declarado: </span>
                  {contingencia.motivo}
                </p>
              )}

              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 12 }}>
                <small style={{ color: 'var(--fx-text-mute)' }}>
                  Desativar faz as <b>próximas</b> notas voltarem a ser transmitidas na hora.
                  As já emitidas em contingência seguem na fila.
                </small>
                <Button
                  type="button"
                  variant="cowork-ghost"
                  disabled={contingenciaForm.processing}
                  onClick={desativarContingencia}
                >
                  {contingenciaForm.processing ? 'Salvando…' : 'Desativar contingência'}
                </Button>
              </div>
            </>
          ) : (
            <>
              <p className="lead">
                Use quando a SEFAZ estiver fora do ar. A nota é emitida e <b>impressa normalmente</b>,
                mas fica aguardando transmissão — o número fiscal <b>é consumido</b> na hora.
              </p>
              <form onSubmit={ativarContingencia} style={{ marginTop: 12 }}>
                {/* US-NFE-071 — modo da NF-e. NFC-e segue off-line em qualquer modo
                    (não existe SEFAZ Virtual de NFC-e). */}
                <span style={{ display: 'block', fontSize: 13, marginBottom: 6 }}>
                  Modo <span style={{ color: 'var(--fx-text-mute)' }}>(NF-e — a NFC-e fica off-line)</span>
                </span>
                <RadioGroup
                  aria-label="Modo da contingência"
                  value={contingenciaForm.data.modo}
                  onValueChange={(v) => contingenciaForm.setData('modo', v as ModoContingencia)}
                  style={{ display: 'flex', flexWrap: 'wrap', gap: 16, alignItems: 'center', marginBottom: 6 }}
                >
                  {MODOS_CONTINGENCIA.map((m) => (
                    <label
                      key={m.value}
                      htmlFor={`contingencia-modo-${m.value}`}
                      title={m.ajuda}
                      style={{ display: 'inline-flex', alignItems: 'center', gap: 6, cursor: 'pointer', fontSize: 13 }}
                    >
                      <RadioGroupItem id={`contingencia-modo-${m.value}`} value={m.value} />
                      <b>{m.rotulo}</b>
                      {contingencia?.svcDaUf === m.value && (
                        <small style={{ color: 'var(--fx-text-mute)' }}>(a da sua UF{contingencia.uf ? `, ${contingencia.uf}` : ''})</small>
                      )}
                    </label>
                  ))}
                </RadioGroup>
                <small style={{ display: 'block', color: 'var(--fx-text-mute)', marginBottom: 12 }}>
                  {MODOS_CONTINGENCIA.find((m) => m.value === contingenciaForm.data.modo)?.ajuda}.
                </small>
                {contingenciaForm.errors.modo && (
                  <small style={{ display: 'block', color: 'var(--bad)', marginBottom: 12 }}>{contingenciaForm.errors.modo}</small>
                )}

                <label htmlFor="contingencia-motivo" style={{ display: 'block', fontSize: 13, marginBottom: 6 }}>
                  Motivo <span style={{ color: 'var(--fx-text-mute)' }}>(fica registrado para o fisco)</span>
                </label>
                <Input
                  id="contingencia-motivo"
                  value={contingenciaForm.data.motivo}
                  onChange={(e) => contingenciaForm.setData('motivo', e.target.value)}
                  placeholder="ex: SEFAZ-SC fora do ar desde as 14h — chamado 12345"
                  maxLength={255}
                />
                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 10 }}>
                  <small style={{ color: 'var(--fx-text-mute)' }}>Mínimo 10 caracteres.</small>
                  <Button
                    type="submit"
                    variant="cowork-ghost"
                    disabled={contingenciaForm.processing || contingenciaForm.data.motivo.trim().length < 10}
                  >
                    {contingenciaForm.processing ? 'Ativando…' : 'Ativar contingência'}
                  </Button>
                </div>
                {contingenciaForm.errors.motivo && (
                  <small style={{ color: 'var(--bad)' }}>{contingenciaForm.errors.motivo}</small>
                )}
              </form>
            </>
          )}
        </section>
        </>
        )}

        {tab === 'series' && (
          series.length === 0 ? (
            <div className="fx-empty">
              <FileText size={20} />
              <b>Nenhuma série fiscal</b>
              <small>A série padrão vem do cadastro da empresa; cada loja que emite como estabelecimento próprio tem a sua.</small>
            </div>
          ) : (
            <section className="fx-cert-card">
              <h3>Séries fiscais</h3>
              <p className="lead">
                As séries que o emissor usa e o próximo número que ele vai dar em cada uma.
              </p>
              <div className="fx-table" style={{ marginTop: 12 }}>
                <table>
                  <thead>
                    <tr>
                      <th style={{ width: 140 }}>Modelo</th>
                      <th style={{ width: 100 }}>Série</th>
                      <th style={{ width: 130, textAlign: 'right' }}>Próximo nº</th>
                      <th style={{ width: 130, textAlign: 'right' }}>Emitidas</th>
                      <th>Onde</th>
                    </tr>
                  </thead>
                  <tbody>
                    {series.map((s) => (
                      <tr key={`${s.modelo}-${s.serie}`}>
                        <td><b>{s.modelo}</b> <small className="fx-mut">({s.modelo === 65 ? 'NFC-e' : 'NF-e'})</small></td>
                        <td className="fx-mono">série {s.serie}</td>
                        <td className="fx-mono fx-strong" style={{ textAlign: 'right' }}>{s.proximo.toLocaleString('pt-BR')}</td>
                        <td className="fx-mono" style={{ textAlign: 'right' }}>{s.emitidas.toLocaleString('pt-BR')}</td>
                        <td><small>{s.filial}</small></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          )
        )}

        {tab === 'sped' && (
          <section className="fx-cert-card">
            <h3>SPED &amp; Livros fiscais</h3>
            <p className="lead">
              O arquivo do mês é gerado em <a href="/fiscal/sped" className="fx-link">Fiscal › SPED</a>.
            </p>
            <div className="fx-callout" role="region" style={{ marginTop: 12 }}>
              <Archive size={16} />
              <div>
                <b>Cada mês é entregue no mês seguinte</b>
                <small>
                  O dia é o do seu estado; confirme com o contador. O sistema gera o arquivo e não registra a entrega.
                </small>
              </div>
            </div>
            <div style={{ marginTop: 14 }}>
              <Button asChild variant="cowork-primary">
                <a href="/fiscal/sped">
                  <Archive size={12} /> Abrir gerador SPED
                </a>
              </Button>
            </div>
          </section>
        )}
      </FxShell>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Config.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
