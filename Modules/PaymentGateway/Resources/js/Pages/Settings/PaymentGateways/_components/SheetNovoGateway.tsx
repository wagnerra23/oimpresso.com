// SheetNovoGateway.tsx — wizard 3 steps (Driver → Credenciais → Vínculo)
// Onda 5 (2026-05-19): wiring backend POST /settings/payment-gateways
import { useState } from 'react';
import { router } from '@inertiajs/react';
import {
  ChevronRight, ChevronLeft, Plus, Check, Shield, ExternalLink,
} from 'lucide-react';
import { Btn } from './atoms-settings';
import CamposInterPorArquivo from './CamposInterPorArquivo';
import { FileField, Field } from './atoms-settings';
import { DRIVERS, TIPOS, cn, type GatewayKey } from '../_lib/gateway-shared';
import type { Account } from '../_lib/gateway-shared';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Segmented } from '@/Components/ui/segmented';
import { Sheet, SheetContent, SheetTitle } from '@/Components/ui/sheet';
import { useDevolverFoco } from '@/Hooks/useDevolverFoco';

interface NfeCertificadoAtivo {
  cnpjTitular: string;
  validoAteBr: string;
  diasRestantes: number;
  vencido: boolean;
  proximoVencer: boolean;
}

interface Props {
  accounts: Account[];
  nfeCertificadoAtivo?: NfeCertificadoAtivo | null;
  /** Driver escolhido no card "Configurar" — abre direto no passo 2. */
  initialDriver?: GatewayKey | null;
  onClose: () => void;
}

const STEPS = ['Banco', 'Credenciais', 'Conta'];

type Requisito = { campo: string; rotulo: string; tamanho?: number };

/**
 * O que cada banco precisa para a credencial funcionar. Sem isso o assistente
 * deixava criar o gateway vazio, e o erro só aparecia no primeiro boleto.
 * 'cert'/'key' são os arquivos; o resto são chaves de config_json.
 */
const REQUISITOS: Partial<Record<GatewayKey, Requisito[]>> = {
  inter: [{ campo: 'client_id', rotulo: 'Client ID' }, { campo: 'client_secret', rotulo: 'Client Secret' }, { campo: 'cert', rotulo: 'certificado' }, { campo: 'key', rotulo: 'chave' }],
  asaas: [{ campo: 'api_key', rotulo: 'API Key' }],
  c6: [{ campo: 'client_id', rotulo: 'Client ID' }, { campo: 'client_secret', rotulo: 'Client Secret' }, { campo: 'cert', rotulo: 'certificado' }, { campo: 'key', rotulo: 'chave' }],
  cora: [{ campo: 'client_id', rotulo: 'Client ID' }, { campo: 'cert', rotulo: 'certificado' }, { campo: 'key', rotulo: 'chave' }],
  sicredi_api: [
    { campo: 'x_api_key', rotulo: 'X-API-Key' },
    { campo: 'codigo_acesso', rotulo: 'código de acesso' },
    { campo: 'cooperativa', rotulo: 'cooperativa (4 dígitos)', tamanho: 4 },
    { campo: 'posto', rotulo: 'posto (2 dígitos)', tamanho: 2 },
    { campo: 'codigo_beneficiario', rotulo: 'código do beneficiário (5 dígitos)', tamanho: 5 },
  ],
  bcb_pix: [{ campo: 'cnpj_recebedor', rotulo: 'CNPJ recebedor' }, { campo: 'cert', rotulo: 'certificado' }, { campo: 'key', rotulo: 'chave' }],
  sicoob_api: [{ campo: 'client_id', rotulo: 'Client ID' }],
  pagarme: [{ campo: 'secret_key', rotulo: 'Secret Key' }],
  inter_cnab: [
    { campo: 'conta', rotulo: 'número da conta' },
    { campo: 'conta_dv', rotulo: 'dígito da conta', tamanho: 1 },
    { campo: 'cedente_nome', rotulo: 'nome da empresa' },
    { campo: 'cedente_documento', rotulo: 'CNPJ (14 dígitos)', tamanho: 14 },
  ],
};

/** Bancos cujo aviso de pagamento é cadastrado pelo oimpresso, não colado no painel do banco. */
const AVISO_PELO_OIMPRESSO: GatewayKey[] = ['c6', 'cora', 'sicredi_api'];

function faltando(
  driver: GatewayKey | null,
  config: Record<string, string>,
  arquivos: { cert: boolean; key: boolean },
): string[] {
  if (!driver) return [];
  return (REQUISITOS[driver] ?? [])
    .filter(r => {
      if (r.campo === 'cert') return !arquivos.cert;
      if (r.campo === 'key') return !arquivos.key;
      const v = (config[r.campo] ?? '').trim();
      return r.tamanho ? v.length !== r.tamanho : v === '';
    })
    .map(r => r.rotulo);
}

export default function SheetNovoGateway({ accounts, nfeCertificadoAtivo, initialDriver = null, onClose }: Props) {
  const devolverFoco = useDevolverFoco();
  const [step, setStep] = useState(initialDriver ? 2 : 1);
  const [driver, setDriver] = useState<GatewayKey | null>(initialDriver);

  // Onda 5: state controlado dos campos
  const [apelido, setApelido] = useState('');
  const [config, setConfig] = useState<Record<string, string>>({});
  const [contaId, setContaId] = useState<string>('');
  const [ambiente, setAmbiente] = useState<'production' | 'sandbox'>('sandbox');
  const [ativo, setAtivo] = useState(true);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // Onda 5+: upload cert/key + senha (Inter PJ · BCB PIX)
  const [certFile, setCertFile] = useState<File | null>(null);
  const [keyFile, setKeyFile] = useState<File | null>(null);
  const [certPassword, setCertPassword] = useState('');

  // US-FIN-046 (2026-05-27): state pfxFile/pfxPassword REMOVIDO.
  // Sicoob API reusa NfeCertificado canon via /fiscal/configuracao/certificado.

  const d = driver ? DRIVERS[driver] : null;
  // Banco com um ambiente só não oferece a escolha: vale o dele, não o que estava marcado.
  const ambienteDoBanco = d && !d.ambientes.includes(ambiente) ? d.ambientes[0] ?? ambiente : ambiente;
  const pendentes = step === 2 ? faltando(driver, config, { cert: certFile !== null, key: keyFile !== null }) : [];
  const canNext = step === 1 ? !!driver : pendentes.length === 0;
  const isLast = step === STEPS.length;

  function setConfigField(key: string, value: string): void {
    setConfig(prev => ({ ...prev, [key]: value }));
  }

  function handleSubmit(): void {
    if (!driver) return;
    setError(null);
    setSubmitting(true);

    const hasFiles = certFile !== null || keyFile !== null;
    const fd = new FormData();
    fd.append('gateway_key', driver);
    fd.append('ambiente', ambienteDoBanco);
    if (apelido) fd.append('nome_display', apelido);
    if (contaId) fd.append('conta_bancaria_id', contaId);
    fd.append('ativo', ativo ? '1' : '0');
    Object.entries(config).forEach(([k, v]) => {
      if (v) fd.append(`config_json[${k}]`, v);
    });
    if (certFile) fd.append('cert_file', certFile);
    if (keyFile) fd.append('key_file', keyFile);
    if (certPassword) fd.append('cert_password', certPassword);
    // US-FIN-046 (2026-05-27): upload pfx_file/pfx_password REMOVIDOS.
    // Sicoob API reusa NfeCertificado canon (single source of truth).

    router.post('/settings/payment-gateways', fd, {
      forceFormData: hasFiles,
      preserveScroll: true,
      onSuccess: () => {
        setSubmitting(false);
        onClose();
      },
      onError: (errors) => {
        setSubmitting(false);
        const firstError = Object.values(errors)[0];
        setError(typeof firstError === 'string' ? firstError : 'Erro ao criar credencial');
      },
      // Site em atualização ou sem conexão não passa por onSuccess nem onError: o botão ficava em "Criando…".
      onFinish: () => setSubmitting(false),
    });
  }

  return (
    <Sheet open onOpenChange={(aberta) => { if (!aberta) onClose(); }}>
      <SheetContent side="right" className="w-full sm:max-w-[640px] gap-0 p-0" aria-describedby={undefined} onCloseAutoFocus={devolverFoco}>
        <SheetTitle className="sr-only">Novo gateway</SheetTitle>

        <div className="pl-5 pr-14 py-3 border-b border-border flex items-center gap-3">
          <div className="flex-1">
            <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium">Novo gateway</div>
            <div className="text-[15px] font-semibold mt-0.5">passo {step} de {STEPS.length}</div>
          </div>
        </div>

        <div className="px-5 py-3 border-b border-border bg-muted/40 flex items-center gap-2 text-[11px]">
          {STEPS.map((s, i) => (
            <div key={i} className="flex items-center gap-1.5">
              <div className={cn(
                'flex items-center gap-1.5',
                step === i + 1 ? 'text-foreground font-semibold' : step > i + 1 ? 'text-success' : 'text-muted-foreground',
              )}>
                <span className={cn(
                  'w-5 h-5 rounded-full grid place-items-center text-[10px] font-bold',
                  step === i + 1 ? 'bg-primary text-primary-foreground' :
                  step > i + 1 ? 'bg-success-soft text-success-fg' :
                  'bg-muted text-muted-foreground',
                )}>
                  {step > i + 1 ? <Check className="h-2.5 w-2.5" /> : i + 1}
                </span>
                {s}
              </div>
              {i < STEPS.length - 1 && <ChevronRight className="h-3 w-3 text-muted-foreground" />}
            </div>
          ))}
        </div>

        <div className="flex-1 overflow-y-auto overflow-x-hidden p-5">
          {step === 1 && (
            <div className="space-y-3">
              <div className="text-[11px] text-muted-foreground">Escolha o banco ou serviço. Cada um aceita tipos diferentes de cobrança.</div>
              <div className="space-y-2">
                {Object.values(DRIVERS).map(opt => (
                  <button key={opt.key} onClick={() => setDriver(opt.key)} className={cn(
                    'w-full text-left rounded-md border p-3 transition flex items-start gap-3',
                    driver === opt.key ? 'border-primary ring-2 ring-primary/20 bg-muted/40' : 'border-border hover:border-muted-foreground hover:bg-muted/50',
                    opt.deprecated && 'opacity-70',
                  )}>
                    <span className={cn('w-9 h-9 rounded-md grid place-items-center text-white text-[13px] font-bold shrink-0', opt.dot)}>{opt.sigla}</span>
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center gap-2">
                        <div className="text-[13px] font-semibold">{opt.nome}</div>
                        {opt.deprecated && <span className="text-[9px] uppercase tracking-widest font-bold px-1.5 py-0.5 rounded bg-warning-soft text-warning-fg">descontinuado</span>}
                        {opt.key === 'bcb_pix' && <span className="text-[9px] uppercase tracking-widest font-bold text-primary">novo</span>}
                      </div>

                      <div className="flex flex-wrap gap-1 mt-1.5">
                        {opt.tipos.map(t => {
                          const tp = TIPOS[t];
                          return <span key={t} className={cn('text-[10px] font-medium px-1.5 py-0.5 rounded', tp?.bg, tp?.fg)}>{tp?.short}</span>;
                        })}
                        <span className="text-[10px] text-muted-foreground ml-1">· {opt.ambientes.join(' / ')}</span>
                      </div>

                      {/* Onda 4e.UI #3: comparativo drivers (taxa/settlement/requirements) */}
                      {opt.pricing && !opt.deprecated && (
                        <div className="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-0.5 text-[10.5px]">
                          {opt.pricing.boleto && (
                            <div className="flex gap-1 min-w-0"><span className="text-muted-foreground shrink-0">Boleto:</span><span className="text-foreground" title={opt.pricing.boleto}>{opt.pricing.boleto}</span></div>
                          )}
                          {opt.pricing.pix && (
                            <div className="flex gap-1 min-w-0"><span className="text-muted-foreground shrink-0">PIX:</span><span className="text-foreground" title={opt.pricing.pix}>{opt.pricing.pix}</span></div>
                          )}
                          {opt.pricing.card && (
                            <div className="flex gap-1 min-w-0"><span className="text-muted-foreground shrink-0">Cartão:</span><span className="text-foreground" title={opt.pricing.card}>{opt.pricing.card}</span></div>
                          )}
                          {opt.pricing.settlement && (
                            <div className="flex gap-1 min-w-0"><span className="text-muted-foreground shrink-0">Liquidação:</span><span className="text-foreground" title={opt.pricing.settlement}>{opt.pricing.settlement}</span></div>
                          )}
                        </div>
                      )}

                      {opt.recommendedFor && !opt.deprecated && (
                        <div className="mt-1.5 text-[10px] text-muted-foreground italic">
                          ↳ {opt.recommendedFor}
                        </div>
                      )}

                      <div className="text-[10px] text-muted-foreground mt-1.5 font-mono truncate" title={opt.cred}>{opt.cred}</div>
                    </div>
                  </button>
                ))}

                <div className="text-[10px] text-muted-foreground italic pt-1">
                  Valores de referência de 2026, dos sites oficiais. Com volume alto, dá para negociar com o banco.
                </div>

                {/* Onda 4e.UI #6 (estado-da-arte 2026-05-23) — pointer pros 21 bancos eduardokum/CNAB.
                    Backend já funciona via Modules/Financeiro/Strategies/CnabDirectStrategy.
                    Cadastro vive em /financeiro/contas-bancarias (fluxo legado UPOS validado). */}
                <a
                  href="/financeiro/contas-bancarias"
                  target="_blank"
                  rel="noopener noreferrer"
                  className="w-full text-left rounded-md border border-dashed border-input p-3 transition flex items-start gap-3 hover:border-muted-foreground hover:bg-muted/50"
                >
                  <span className="w-9 h-9 rounded-md grid place-items-center text-foreground text-[12px] font-bold shrink-0 bg-muted border border-input">BC</span>
                  <div className="flex-1 min-w-0">
                    <div className="flex items-center gap-2">
                      <div className="text-[13px] font-semibold">Boleto bancário tradicional (CNAB)</div>
                      <span className="text-[9px] uppercase tracking-widest font-bold px-1.5 py-0.5 rounded bg-muted text-muted-foreground">21 bancos</span>
                    </div>
                    <div className="text-[10.5px] text-muted-foreground mt-1.5 leading-snug">
                      BB · Bradesco · Itaú · Sicredi · Sicoob · Cresol · Ailos · Caixa · Santander · Banrisul · BNB · BTG · Fibra · HSBC · Delbank · Rendimento · Pine · Ourinvest · Unicred · Inter · C6
                    </div>

                    <div className="text-[10px] text-muted-foreground mt-1.5">
                      Cadastre em Contas bancárias, no Financeiro. O pagamento aparece quando você importa o arquivo de retorno do banco.
                    </div>
                  </div>
                  <ExternalLink className="h-3.5 w-3.5 text-muted-foreground self-start mt-1" />
                </a>
              </div>
            </div>
          )}

          {step === 2 && d && (
            <div className="space-y-3">
              <Field label="Apelido">
                <Input
                  value={apelido}
                  onChange={e => setApelido(e.target.value)}
                  placeholder={`ex: ${d.nome} · Operacional`}
                  className="h-8 text-[12.5px]"
                />
              </Field>
              <div className="bg-muted/40 border border-border rounded p-3 text-[11px] text-foreground mb-3">
                <strong>{d.nome}:</strong> {d.cred}
              </div>

              {/* Onda 4e.UI #5 — deep-link pro painel do PSP onde gerar credencial */}
              {d.credentialSource && (
                <a
                  href={d.credentialSource.url}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="flex items-start gap-2 bg-info-soft border border-info/20 rounded p-2.5 text-[11px] text-info-fg hover:border-info/50 transition mb-3"
                >
                  <ExternalLink className="h-3.5 w-3.5 mt-0.5 shrink-0" />
                  <div className="flex-1">
                    <div className="font-medium">Onde gerar a credencial</div>
                    <div className="text-info-fg">{d.credentialSource.label}</div>
                  </div>
                </a>
              )}
              {d.key === 'inter' && <>
                <Field label="Client ID">
                  <Input
                    value={config.client_id ?? ''}
                    onChange={e => setConfigField('client_id', e.target.value)}
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <Field label="Client Secret">
                  <Input
                    type="password"
                    value={config.client_secret ?? ''}
                    onChange={e => setConfigField('client_secret', e.target.value)}
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <Field label="Webhook secret (opcional)">
                  <Input
                    type="password"
                    value={config.webhook_secret ?? ''}
                    onChange={e => setConfigField('webhook_secret', e.target.value)}
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <FileField
                    label="Certificado .crt"
                    accept=".crt,.pem,.cer"
                    onFile={setCertFile}
                    selectedFileName={certFile?.name}
                    hint="Inter PJ A1 (32KB max)"
                  />
                  <FileField
                    label="Chave .key"
                    accept=".key,.pem"
                    onFile={setKeyFile}
                    selectedFileName={keyFile?.name}
                    hint="Chave privada (32KB max)"
                  />
                </div>
                <div className="bg-muted/40 border border-border rounded p-2.5 text-[10.5px] text-foreground">
                  Em produção, o Inter exige o certificado e a chave da conta PJ; no sandbox, não. Os arquivos ficam guardados sem acesso público.
                </div>
              </>}
              {d.key === 'asaas' && <>
                <Field label="API Key">
                  <Input
                    type="password"
                    value={config.api_key ?? ''}
                    onChange={e => setConfigField('api_key', e.target.value)}
                    placeholder="$aact_..."
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <Field label="Webhook secret">
                  <Input
                    type="password"
                    value={config.webhook_secret ?? ''}
                    onChange={e => setConfigField('webhook_secret', e.target.value)}
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
              </>}
              {d.key === 'c6' && <>
                <Field label="Client ID">
                  <Input
                    value={config.client_id ?? ''}
                    onChange={e => setConfigField('client_id', e.target.value)}
                    autoComplete="off"
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <Field label="Client Secret">
                  <Input
                    type="password"
                    autoComplete="new-password"
                    value={config.client_secret ?? ''}
                    onChange={e => setConfigField('client_secret', e.target.value)}
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <FileField
                    label="Certificado .crt"
                    accept=".crt,.pem,.cer"
                    onFile={setCertFile}
                    selectedFileName={certFile?.name}
                    hint="O arquivo do C6 vem sem extensão: renomeie para .crt"
                  />
                  <FileField
                    label="Chave .key"
                    accept=".key,.pem"
                    onFile={setKeyFile}
                    selectedFileName={keyFile?.name}
                    hint="Renomeie para .key · nunca exibida"
                  />
                </div>
                <Field label="Chave Pix aleatória (opcional)">
                  <Input
                    value={config.pix_chave_evp ?? ''}
                    onChange={e => setConfigField('pix_chave_evp', e.target.value)}
                    placeholder="cadastrada no C6 · põe o Pix no boleto"
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <div className="bg-muted border border-border rounded p-2.5 text-[10.5px] text-muted-foreground">
                  O C6 exige o certificado em toda chamada, inclusive no sandbox. Carteira 21 no sandbox e 15 em produção.
                </div>
              </>}
              {d.key === 'cora' && <>
                <Field label="Client ID">
                  <Input
                    value={config.client_id ?? ''}
                    onChange={e => setConfigField('client_id', e.target.value)}
                    placeholder="int-…"
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <FileField
                    label="Certificado .pem"
                    accept=".pem,.crt,.cer"
                    onFile={setCertFile}
                    selectedFileName={certFile?.name}
                    hint="certificate.pem da Cora"
                  />
                  <FileField
                    label="Chave .key"
                    accept=".key,.pem"
                    onFile={setKeyFile}
                    selectedFileName={keyFile?.name}
                    hint="private-key.key · nunca exibida"
                  />
                </div>
                <div className="bg-muted border border-border rounded p-2.5 text-[10.5px] text-muted-foreground">
                  A Cora não usa client secret: o certificado e a chave entram em toda chamada. Stage e produção têm pares diferentes.
                  Depois de salvar, o suporte do oimpresso ativa o aviso automático de pagamento desta conta.
                </div>
              </>}
              {d.key === 'inter_cnab' && <CamposInterPorArquivo config={config} definir={setConfigField} />}
              {d.key === 'sicredi_api' && <>
                <Field label="X-API-Key">
                  <Input
                    type="password"
                    value={config.x_api_key ?? ''}
                    onChange={e => setConfigField('x_api_key', e.target.value)}
                    placeholder="access token do Portal do Desenvolvedor"
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <Field label="Código de acesso">
                  <Input
                    type="password"
                    value={config.codigo_acesso ?? ''}
                    onChange={e => setConfigField('codigo_acesso', e.target.value)}
                    placeholder="gerado no Internet Banking"
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <Field label="Cooperativa">
                    <Input
                      value={config.cooperativa ?? ''}
                      onChange={e => setConfigField('cooperativa', e.target.value.replace(/\D/g, ''))}
                      placeholder="4 dígitos"
                      inputMode="numeric"
                      className="h-8 text-[12.5px] font-mono"
                    />
                  </Field>
                  <Field label="Posto">
                    <Input
                      value={config.posto ?? ''}
                      onChange={e => setConfigField('posto', e.target.value.replace(/\D/g, ''))}
                      placeholder="2 dígitos"
                      inputMode="numeric"
                      className="h-8 text-[12.5px] font-mono"
                    />
                  </Field>
                  <Field label="Código do beneficiário">
                    <Input
                      value={config.codigo_beneficiario ?? ''}
                      onChange={e => setConfigField('codigo_beneficiario', e.target.value.replace(/\D/g, ''))}
                      placeholder="5 dígitos"
                      inputMode="numeric"
                      className="h-8 text-[12.5px] font-mono"
                    />
                  </Field>
                </div>
                <div className="bg-muted border border-border rounded p-2.5 text-[10.5px] text-muted-foreground">
                  O Sicredi não usa certificado: entra a chave da API do Portal do Desenvolvedor e o código de acesso gerado no Internet Banking (Cobrança → Código de Acesso). Boleto híbrido, com Pix.
                  O aviso automático de pagamento só existe em produção: depois de salvar, o suporte do oimpresso o ativa para esta conta.
                </div>
              </>}
              {d.key === 'bcb_pix' && <>
                <Field label="CNPJ recebedor">
                  <Input
                    value={config.cnpj_recebedor ?? ''}
                    onChange={e => setConfigField('cnpj_recebedor', e.target.value)}
                    placeholder="apenas números"
                    className="h-8 text-[12.5px] font-mono"
                  />
                </Field>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <FileField
                    label="Cert mTLS ICP-Brasil .crt"
                    accept=".crt,.pem,.cer"
                    onFile={setCertFile}
                    selectedFileName={certFile?.name}
                  />
                  <FileField
                    label="Chave .key"
                    accept=".key,.pem"
                    onFile={setKeyFile}
                    selectedFileName={keyFile?.name}
                  />
                </div>
                <Field label="Senha do certificado (opcional)">
                  <Input
                    type="password"
                    value={certPassword}
                    onChange={e => setCertPassword(e.target.value)}
                    className="h-8 text-[12.5px] font-mono"
                  />
                </Field>
                <div className="bg-muted/40 border border-border rounded p-2.5 text-[10.5px] text-foreground">
                  Cert ICP-Brasil ⇄ CNPJ recebedor homologado no BCB. Resolução BCB 380/2024.
                </div>
              </>}
              {d.key === 'sicoob_api' && <>
                <Field label="Client ID">
                  <Input
                    value={config.client_id ?? ''}
                    onChange={e => setConfigField('client_id', e.target.value)}
                    placeholder="9b5e0aac-..."
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <Field label="Client Secret">
                  <Input
                    type="password"
                    value={config.client_secret ?? ''}
                    onChange={e => setConfigField('client_secret', e.target.value)}
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <Field label="Convênio (numero_cliente)">
                    <Input
                      value={config.numero_cliente ?? ''}
                      onChange={e => setConfigField('numero_cliente', e.target.value)}
                      placeholder="código cedente"
                      className="h-8 text-[12.5px] font-mono"
                    />
                  </Field>
                  <Field label="Carteira">
                    <Select
                      value={config.codigo_modalidade ?? '1'}
                      onValueChange={v => setConfigField('codigo_modalidade', v)}
                    >
                      <SelectTrigger variant="shadcn" size="sm" aria-label="Carteira" className="w-full text-[12.5px]">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="1">1 — Simples</SelectItem>
                        <SelectItem value="3">3 — Caucionada</SelectItem>
                      </SelectContent>
                    </Select>
                  </Field>
                  <Field label="Conta corrente">
                    <Input
                      value={config.numero_conta ?? ''}
                      onChange={e => setConfigField('numero_conta', e.target.value)}
                      className="h-8 text-[12.5px] font-mono"
                    />
                  </Field>
                </div>
                <Field label="Webhook secret">
                  <Input
                    type="password"
                    value={config.webhook_secret ?? ''}
                    onChange={e => setConfigField('webhook_secret', e.target.value)}
                    placeholder="HMAC-SHA256 raw body (header x-sicoob-signature)"
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>

                {/* US-FIN-046 (2026-05-27) — Sicoob reusa NfeCertificado A1 (single source).
                    Mostra status do cert ativo OU pede pra cadastrar em /fiscal. */}
                {nfeCertificadoAtivo ? (
                  <div className={cn(
                    'border rounded p-2.5 text-[10.5px]',
                    nfeCertificadoAtivo.vencido
                      ? 'bg-destructive-soft border-destructive/20 text-destructive-fg'
                      : nfeCertificadoAtivo.proximoVencer
                        ? 'bg-warning-soft border-warning/20 text-warning-fg'
                        : 'bg-[var(--pos-soft)] border-[var(--pos)]/30 text-success-fg',
                  )}>
                    <div className="font-semibold mb-0.5">
                      {nfeCertificadoAtivo.vencido
                        ? '⚠️ Cert A1 VENCIDO em ' + nfeCertificadoAtivo.validoAteBr
                        : nfeCertificadoAtivo.proximoVencer
                          ? `⚠️ Cert A1 vence em ${nfeCertificadoAtivo.diasRestantes}d (${nfeCertificadoAtivo.validoAteBr})`
                          : '✅ Certificado A1 ICP-Brasil ativo'}
                    </div>
                    CNPJ titular <span className="font-mono">{nfeCertificadoAtivo.cnpjTitular}</span> · válido até{' '}
                    <span className="font-mono">{nfeCertificadoAtivo.validoAteBr}</span> ({nfeCertificadoAtivo.diasRestantes}d).
                    Sicoob API reusa este certificado — mesmo usado pra NFe SEFAZ.
                    {(nfeCertificadoAtivo.vencido || nfeCertificadoAtivo.proximoVencer) && (
                      <>
                        {' · '}
                        <a href="/fiscal/configuracao/certificado" target="_blank" rel="noopener noreferrer" className="underline">
                          Renovar em Fiscal
                        </a>
                      </>
                    )}
                  </div>
                ) : (
                  <div className="bg-warning-soft border border-warning/20 rounded p-2.5 text-[10.5px] text-warning-fg">
                    <div className="font-semibold mb-0.5">⚠️ Cadastre o certificado A1 da empresa em Fiscal</div>
                    Sicoob API exige cert ICP-Brasil A1 do CNPJ — mesmo que NFe SEFAZ usa.{' '}
                    <a href="/fiscal/configuracao/certificado" target="_blank" rel="noopener noreferrer" className="underline font-medium">
                      Ir pra /fiscal/configuracao/certificado
                    </a>
                    . Depois volta aqui pra finalizar o cadastro Sicoob.
                  </div>
                )}
              </>}
              {d.key === 'pagarme' && <>
                <Field label="Secret Key">
                  <Input
                    type="password"
                    value={config.secret_key ?? ''}
                    onChange={e => setConfigField('secret_key', e.target.value)}
                    placeholder="sk_test_... ou sk_live_..."
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <Field label="Webhook Secret">
                  <Input
                    type="password"
                    value={config.webhook_secret ?? ''}
                    onChange={e => setConfigField('webhook_secret', e.target.value)}
                    placeholder="whsec_••• (validação HMAC X-Hub-Signature-256)"
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <div className="bg-muted/40 border border-border rounded p-2.5 text-[10.5px] text-foreground">
                  Sandbox via prefixo <span className="font-mono">sk_test_</span> · Production via <span className="font-mono">sk_live_</span>. Webhook secret é configurado no dashboard Pagar.me em Integrações → Webhooks.
                </div>
              </>}

              <div className="pt-2 border-t border-border mt-3 flex items-center gap-2 text-[10.5px] text-muted-foreground">
                <Shield className="h-3 w-3 shrink-0" />
                Depois de salvar, use “Testar todos”, no topo da tela, para conferir a conexão com o banco.
              </div>
            </div>
          )}

          {step === 3 && d && (
            <div className="space-y-3">
              <Field label="Conta bancária que recebe">
                <Select
                  value={contaId || '__none__'}
                  onValueChange={v => setContaId(v === '__none__' ? '' : v)}
                >
                  <SelectTrigger variant="shadcn" size="sm" aria-label="Conta bancária que recebe" className="w-full text-[12.5px]">
                    <SelectValue placeholder="— escolha a conta —" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__none__">— sem conta vinculada —</SelectItem>
                    {accounts.map(a => <SelectItem key={a.id} value={String(a.id)}>{a.name}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Field>
              {!contaId && (
                <div role="status" className="bg-warning-soft border border-warning/20 rounded p-2.5 text-[11px] text-warning-fg">
                  <strong>Sem conta vinculada, o boleto pago não dá baixa no título nem aparece na conciliação.</strong>
                  {accounts.length === 0
                    ? <> Nenhuma conta bancária cadastrada nesta empresa: cadastre em <a href="/account/account" className="underline font-medium">Contas bancárias</a> e volte aqui.</>
                    : <> Escolha acima a conta onde o {d.nome} deposita o dinheiro.</>}
                </div>
              )}
              <Field label="Ambiente inicial">
                  <Segmented
                    aria-label="Ambiente"
                    value={ambienteDoBanco}
                    onValueChange={v => setAmbiente(v as 'production' | 'sandbox')}
                    options={d.ambientes.map(a => ({ value: a, label: a === 'production' ? 'produção' : 'sandbox' }))}
                  />
              </Field>
              <div className="flex items-center gap-3 py-1.5">
                <Checkbox
                  id="gw-ativo"
                  checked={ativo}
                  onCheckedChange={v => setAtivo(v === true)}
                />
                <label htmlFor="gw-ativo" className="cursor-pointer">
                  <div className="text-[12.5px] text-foreground">Ativar imediatamente</div>
                  <div className="text-[10.5px] text-muted-foreground">se desligado, gateway fica cadastrado mas não emite cobrança</div>
                </label>
              </div>
              <div className="bg-muted/40 border border-border rounded p-3 text-[11px] text-foreground">
                O gateway fica disponível só para esta empresa.{' '}
                {d.key === 'inter_cnab'
                  ? <>O pagamento aparece quando você envia aqui o arquivo de retorno do Inter.</>
                  : AVISO_PELO_OIMPRESSO.includes(d.key as GatewayKey)
                  ? <>O aviso automático de pagamento do {d.nome} é ativado pelo suporte do oimpresso depois de salvar.</>
                  : <>Depois de salvar, abra o gateway na lista, copie o endereço do aviso de pagamento e cole no painel do {d.nome}.</>}
              </div>
              {error && (
                <div className="bg-destructive-soft border border-destructive/20 rounded p-2.5 text-[11px] text-destructive-fg">
                  {error}
                </div>
              )}
            </div>
          )}
        </div>

        <div className="border-t border-border p-3 flex flex-wrap items-center gap-2 bg-muted/40">
          {step > 1 && <Btn variant="outline" onClick={() => setStep(s => s - 1)}><ChevronLeft className="h-3 w-3" />Voltar</Btn>}
          <div className="flex-1" />
          <Btn variant="outline" onClick={onClose}>Cancelar</Btn>
          {pendentes.length > 0 && (
            <span className="text-[10.5px] text-muted-foreground mr-1 truncate max-w-[260px]" title={`Falta: ${pendentes.join(', ')}`}>
              Falta: {pendentes.join(', ')}
            </span>
          )}
          {!isLast && (
            <Btn variant="primary" onClick={() => canNext && setStep(s => s + 1)} disabled={!canNext}>
              Avançar<ChevronRight className="h-3 w-3" />
            </Btn>
          )}
          {isLast && (
            <Btn variant="primary" onClick={handleSubmit} disabled={submitting}>
              <Plus className="h-3 w-3" />{submitting ? 'Criando…' : 'Criar gateway'}
            </Btn>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
}
