// DrawerGateway.tsx — drawer 4 tabs (Identificação · Credenciais · Webhook · Health)
// Onda 5+ (2026-05-19): wiring backend PUT /settings/payment-gateways/{id}
import { useEffect, useState, type KeyboardEvent as ReactKeyboardEvent } from 'react';
import { router } from '@inertiajs/react';
import {
  X, Copy, Shield, RefreshCw, Zap, Check, Trash2, History, Plus, Minus, ExternalLink,
} from 'lucide-react';
import { Btn, KpiCard } from './atoms-settings';
import CamposInterPorArquivo from './CamposInterPorArquivo';
import {
  HealthBadge, Toggle, FileField, Field,
} from './atoms-settings';
import {
  DRIVERS, cn, copiar, fmtDate, type GatewayKey,
} from '../_lib/gateway-shared';
import type { SettingsGateway, Account } from '../_lib/gateway-shared';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Input } from '@/Components/ui/input';
import { Segmented } from '@/Components/ui/segmented';
import { Sheet, SheetContent, SheetTitle } from '@/Components/ui/sheet';
import { useDevolverFoco } from '@/Hooks/useDevolverFoco';

type Tab = 'identificacao' | 'credenciais' | 'webhook' | 'health' | 'historico';

const ABAS: ReadonlyArray<{ id: Tab; label: string }> = [
  { id: 'identificacao', label: 'Identificação' },
  { id: 'credenciais',   label: 'Credenciais' },
  { id: 'webhook',       label: 'Webhook' },
  { id: 'health',        label: 'Health' },
  { id: 'historico',     label: 'Histórico' },
];

interface HistoryEntry {
  id: number;
  when: string;
  when_iso: string;
  who: string;
  action: string;
  event: string;
  diff?: { field: string; from: unknown; to: unknown };
}

interface WebhookEvent {
  id: number;
  when: string;
  when_iso: string;
  evento: string | null;
  gateway_event_id: string | null;
  signature_valid: boolean;
  processed_at: string | null;
  error_message: string | null;
  cobranca_id: number | null;
}

// Onda 4e gap #3 (audit 2026-05-23): quota tracking MVP.
interface QuotaPayload {
  month: string;        // "2026-05"
  counts: Record<string, number>;
  total: number;
  gateway_key: string | null;
}

interface Props {
  gateway: SettingsGateway;
  accounts: Account[];
  onClose: () => void;
  onToggle: (newVal: boolean) => void;
  initialTab?: Tab;
}

export default function DrawerGateway({ gateway, accounts, onClose, onToggle, initialTab = 'identificacao' }: Props) {
  const devolverFoco = useDevolverFoco();
  const d = DRIVERS[gateway.driver as GatewayKey];
  const acct = accounts.find(a => a.id === gateway.account_id);
  const webhook = gateway.webhook;
  const [tab, setTab] = useState<Tab>(initialTab);

  // Setas, Home e End trocam de aba (padrão WAI-ARIA de tabs); a aba escolhida recebe o foco.
  const moverAba = (e: ReactKeyboardEvent<HTMLButtonElement>) => {
    const i = ABAS.findIndex(a => a.id === tab);
    const alvo = e.key === 'ArrowRight' ? (i + 1) % ABAS.length
      : e.key === 'ArrowLeft' ? (i - 1 + ABAS.length) % ABAS.length
      : e.key === 'Home' ? 0
      : e.key === 'End' ? ABAS.length - 1
      : -1;
    const proxima = ABAS[alvo];
    if (!proxima) return;
    e.preventDefault();
    setTab(proxima.id);
    document.getElementById(`gw-aba-${proxima.id}`)?.focus();
  };
  const [testStatus, setTestStatus] = useState<'idle' | 'testando' | 'ok' | 'fail'>('idle');

  // Onda 5+: state controlado pra edit
  const [apelido, setApelido] = useState(gateway.nome);
  const [ambiente, setAmbiente] = useState<'production' | 'sandbox'>(gateway.ambiente);
  const [contaId, setContaId] = useState<string>(gateway.account_id ? String(gateway.account_id) : '');
  const [config, setConfig] = useState<Record<string, string>>({});
  const [certFile, setCertFile] = useState<File | null>(null);
  const [keyFile, setKeyFile] = useState<File | null>(null);
  const [certPassword, setCertPassword] = useState('');
  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState<string | null>(null);
  const [confirmDelete, setConfirmDelete] = useState(false);
  const [deleting, setDeleting] = useState(false);

  // Onda 4e.UI (gap P0 estado-da-arte 2026-05-23): histórico de auditoria
  const [historyEntries, setHistoryEntries] = useState<HistoryEntry[] | null>(null);
  const [historyLoading, setHistoryLoading] = useState(false);
  const [historyError, setHistoryError] = useState<string | null>(null);

  // Onda 4e.UI #2: eventos webhook recebidos (lista read-only — replay em backlog)
  const [webhookEvents, setWebhookEvents] = useState<WebhookEvent[] | null>(null);
  const [webhookEventsLoading, setWebhookEventsLoading] = useState(false);
  const [webhookEventsError, setWebhookEventsError] = useState<string | null>(null);

  // Onda 4e gap #3 (audit 2026-05-23): quota tracking — lazy fetch quando tab Health ativada
  const [quota, setQuota] = useState<QuotaPayload | null>(null);
  const [quotaLoading, setQuotaLoading] = useState(false);

  useEffect(() => {
    if (tab !== 'webhook' || webhookEvents !== null || webhookEventsLoading) return;
    setWebhookEventsLoading(true);
    setWebhookEventsError(null);
    fetch(`/settings/payment-gateways/${gateway.id}/webhook-events`, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    })
      .then(r => r.ok ? r.json() : Promise.reject(`HTTP ${r.status}`))
      .then((data: { events: WebhookEvent[] }) => {
        setWebhookEvents(data.events ?? []);
        setWebhookEventsLoading(false);
      })
      .catch(err => {
        setWebhookEventsError(String(err));
        setWebhookEvents([]);
        setWebhookEventsLoading(false);
      });
  }, [tab, gateway.id, webhookEvents, webhookEventsLoading]);

  // Onda 4e gap #3: lazy fetch quota quando tab Health ativada
  useEffect(() => {
    if (tab !== 'health' || quota !== null || quotaLoading) return;
    setQuotaLoading(true);
    fetch(`/settings/payment-gateways/${gateway.id}/quota`, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    })
      .then(r => r.ok ? r.json() : Promise.reject(`HTTP ${r.status}`))
      .then((data: QuotaPayload) => {
        setQuota(data);
        setQuotaLoading(false);
      })
      .catch(() => {
        setQuota({ month: '', counts: {}, total: 0, gateway_key: null });
        setQuotaLoading(false);
      });
  }, [tab, gateway.id, quota, quotaLoading]);

  useEffect(() => {
    if (tab !== 'historico' || historyEntries !== null || historyLoading) return;
    setHistoryLoading(true);
    setHistoryError(null);
    fetch(`/settings/payment-gateways/${gateway.id}/history`, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    })
      .then(r => r.ok ? r.json() : Promise.reject(`HTTP ${r.status}`))
      .then((data: { entries: HistoryEntry[] }) => {
        setHistoryEntries(data.entries ?? []);
        setHistoryLoading(false);
      })
      .catch(err => {
        setHistoryError(String(err));
        setHistoryEntries([]);
        setHistoryLoading(false);
      });
  }, [tab, gateway.id, historyEntries, historyLoading]);

  function setConfigField(key: string, value: string): void {
    setConfig(prev => ({ ...prev, [key]: value }));
  }

  function handleSave(): void {
    setSaveError(null);
    setSaving(true);

    const hasFiles = certFile !== null || keyFile !== null;
    const fd = new FormData();
    fd.append('_method', 'PUT');
    fd.append('nome_display', apelido);
    fd.append('ambiente', ambiente);
    if (contaId) fd.append('conta_bancaria_id', contaId); else fd.append('conta_bancaria_id', '');
    // Apenas envia config fields preenchidos — backend faz merge com config_json existente
    Object.entries(config).forEach(([k, v]) => {
      if (v) fd.append(`config_json[${k}]`, v);
    });
    if (certFile) fd.append('cert_file', certFile);
    if (keyFile) fd.append('key_file', keyFile);
    if (certPassword) fd.append('cert_password', certPassword);

    router.post(`/settings/payment-gateways/${gateway.id}`, fd, {
      forceFormData: hasFiles,
      preserveScroll: true,
      onSuccess: () => {
        setSaving(false);
        onClose();
      },
      onError: (errors) => {
        setSaving(false);
        const firstError = Object.values(errors)[0];
        setSaveError(typeof firstError === 'string' ? firstError : 'Erro ao salvar');
      },
    });
  }

  function handleDelete(): void {
    setSaveError(null);
    setDeleting(true);
    router.delete(`/settings/payment-gateways/${gateway.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        setDeleting(false);
        onClose();
      },
      onError: (errors) => {
        setDeleting(false);
        setConfirmDelete(false);
        const firstError = Object.values(errors)[0];
        setSaveError(typeof firstError === 'string' ? firstError : 'Erro ao excluir');
      },
    });
  }

  const testar = () => {
    setTestStatus('testando');
    // POST /settings/payment-gateways/{id}/health-check
    fetch(`/settings/payment-gateways/${gateway.id}/health-check`, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content || '',
        'Accept': 'application/json',
      },
    })
      .then(r => r.json())
      .then(j => setTestStatus(j.status === 'ok' ? 'ok' : 'fail'))
      .catch(() => setTestStatus('fail'));
  };

  if (!d) return null;

  return (
    <Sheet open onOpenChange={(aberta) => { if (!aberta) onClose(); }}>
      <SheetContent side="right" className="w-full sm:max-w-[640px] gap-0 p-0" aria-describedby={undefined} onCloseAutoFocus={devolverFoco}>
        <SheetTitle className="sr-only">{`Gateway ${gateway.nome}`}</SheetTitle>

        <div className="pl-5 pr-14 py-3 border-b border-border flex items-center gap-3">
          <span className={cn('w-9 h-9 rounded-md grid place-items-center text-white text-[12px] font-bold shrink-0', d.dot)}>{d.sigla}</span>
          <div className="flex-1 min-w-0">
            <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium">Gateway #{gateway.id} · {d.nome}</div>
            <div className="text-[15px] font-semibold mt-0.5 truncate">{gateway.nome}</div>
          </div>
          <HealthBadge status={gateway.health} />
        </div>

        {/* Tabs */}
        <div className="border-b border-border bg-muted/40 px-5">
          <div className="flex gap-1 overflow-x-auto overflow-y-hidden" role="tablist" aria-label="Seções do gateway">
            {(ABAS).map(t => (
              <button key={t.id} onClick={() => setTab(t.id)} role="tab" aria-selected={tab === t.id}
                id={`gw-aba-${t.id}`} aria-controls="gw-painel" tabIndex={tab === t.id ? 0 : -1} type="button" onKeyDown={moverAba}
                className={cn(
                  'h-9 px-3 text-[12px] border-b-2 -mb-px transition',
                  tab === t.id ? 'border-primary text-foreground font-medium' : 'border-transparent text-muted-foreground hover:text-foreground',
                )}>{t.label}</button>
            ))}
          </div>
        </div>

        <div id="gw-painel" role="tabpanel" aria-labelledby={`gw-aba-${tab}`} tabIndex={0} className="flex-1 overflow-auto px-5 py-4 space-y-4 outline-none focus-visible:ring-2 focus-visible:ring-ring/50">

          {tab === 'identificacao' && (
            <div className="space-y-3">
              <Field label="Apelido">
                <Input
                  value={apelido}
                  onChange={e => setApelido(e.target.value)}
                  className="h-8 text-[12.5px]"
                />
              </Field>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <Field label="Banco">
                  <div className="h-8 bg-muted/40 border border-input rounded px-2 flex items-center gap-2 text-[12.5px]">
                    <span className={cn('w-2 h-2 rounded-sm', d.dot)} />
                    <span>{d.nome}</span>
                    <span className="text-[10.5px] text-muted-foreground ml-auto font-mono">{d.key}</span>
                  </div>
                </Field>
                <Field label="Ambiente">
                  <Segmented
                    aria-label="Ambiente"
                    value={ambiente}
                    onValueChange={v => setAmbiente(v as 'production' | 'sandbox')}
                    options={d.ambientes.map(a => ({ value: a, label: a === 'production' ? 'produção' : 'sandbox' }))}
                  />
                </Field>
              </div>
              <Field label="Conta destino">
                <Select
                  value={contaId || '__none__'}
                  onValueChange={v => setContaId(v === '__none__' ? '' : v)}
                >
                  <SelectTrigger variant="shadcn" size="sm" aria-label="Conta destino" className="w-full text-[12.5px]">
                    <SelectValue placeholder="— sem vínculo —" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__none__">— sem vínculo —</SelectItem>
                    {accounts.map(a => <SelectItem key={a.id} value={String(a.id)}>{a.name}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Field>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <Field label="Status"><Toggle on={gateway.ativo} onConfirm={onToggle} /></Field>
                <Field label="Criado em"><div className="text-[12.5px] py-1">{gateway.created_at ? fmtDate(gateway.created_at) : '—'}</div></Field>
              </div>
              {acct && (
                <div className="text-[11px] text-muted-foreground bg-muted/40 border border-border rounded p-2.5">
                  <strong>{acct.name}</strong>
                  {acct.banco && <> · {acct.banco}{acct.agencia ? ` · Ag ${acct.agencia}` : ''}{acct.conta ? ` · Cc ${acct.conta}` : ''}</>}
                </div>
              )}
            </div>
          )}

          {tab === 'credenciais' && (
            <div className="space-y-3">
              <div className="text-[10.5px] text-muted-foreground bg-muted/40 border border-border rounded px-3 py-2 leading-snug">
                {d.cred} <strong>Deixe em branco pra manter o valor atual</strong> — só campos preenchidos são atualizados.
              </div>

              {/* Onda 4e.UI #5 — deep-link pro painel do PSP onde gerar/rotacionar */}
              {d.credentialSource && !d.deprecated && (
                <a
                  href={d.credentialSource.url}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="flex items-start gap-2 bg-info-soft border border-info/20 rounded p-2.5 text-[11px] text-info-fg hover:border-info/50 transition"
                >
                  <ExternalLink className="h-3.5 w-3.5 mt-0.5 shrink-0" />
                  <div className="flex-1">
                    <div className="font-medium">Onde gerar/rotacionar a credencial</div>
                    <div className="text-info-fg">{d.credentialSource.label}</div>
                  </div>
                </a>
              )}
              {d.key === 'inter' && (
                <>
                  <Field label="Client ID (atualizar)">
                    <Input
                      value={config.client_id ?? ''}
                      onChange={e => setConfigField('client_id', e.target.value)}
                      className="h-8 text-[11.5px] font-mono"
                      placeholder="•••••• (digite novo pra trocar)"
                    />
                  </Field>
                  <Field label="Client Secret (atualizar)">
                    <Input
                      type="password"
                      value={config.client_secret ?? ''}
                      onChange={e => setConfigField('client_secret', e.target.value)}
                      placeholder="•••••••••••••••• (digite novo pra trocar)"
                      className="h-8 text-[11.5px] font-mono"
                    />
                  </Field>
                  <Field label="Webhook secret (atualizar)">
                    <Input
                      type="password"
                      value={config.webhook_secret ?? ''}
                      onChange={e => setConfigField('webhook_secret', e.target.value)}
                      placeholder="•••••• (opcional)"
                      className="h-8 text-[11.5px] font-mono"
                    />
                  </Field>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <FileField
                      label="Certificado .crt (substituir)"
                      accept=".crt,.pem,.cer"
                      onFile={setCertFile}
                      selectedFileName={certFile?.name}
                      hint="Inter PJ A1 (32KB max)"
                    />
                    <FileField
                      label="Chave .key (substituir)"
                      accept=".key,.pem"
                      onFile={setKeyFile}
                      selectedFileName={keyFile?.name}
                      hint="Chave privada (32KB max)"
                    />
                  </div>
                </>
              )}
              {d.key === 'c6' && (
                <>
                  <Field label="Client ID (atualizar)">
                    <Input
                      value={config.client_id ?? ''}
                      onChange={e => setConfigField('client_id', e.target.value)}
                      className="h-8 text-[11.5px] font-mono"
                    />
                  </Field>
                  <Field label="Client Secret (atualizar)">
                    <Input
                      type="password"
                      value={config.client_secret ?? ''}
                      onChange={e => setConfigField('client_secret', e.target.value)}
                      placeholder="•••••••••••••••• (digite novo pra trocar)"
                      className="h-8 text-[11.5px] font-mono"
                    />
                  </Field>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <FileField
                      label="Certificado .crt (substituir)"
                      accept=".crt,.pem,.cer"
                      onFile={setCertFile}
                      selectedFileName={certFile?.name}
                      hint="O arquivo do C6 vem sem extensão: renomeie para .crt"
                    />
                    <FileField
                      label="Chave .key (substituir)"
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
                </>
              )}
              {d.key === 'cora' && <>
                <Field label="Client ID (atualizar)">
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
                  Depois de salvar, o suporte do oimpresso ativa o aviso de pagamento.
                </div>
              </>}
              {d.key === 'inter_cnab' && <CamposInterPorArquivo config={config} definir={setConfigField} atualizar />}
              {d.key === 'sicredi_api' && <>
                <Field label="X-API-Key (atualizar)">
                  <Input
                    type="password"
                    value={config.x_api_key ?? ''}
                    onChange={e => setConfigField('x_api_key', e.target.value)}
                    placeholder="access token do Portal do Desenvolvedor"
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <Field label="Código de acesso (atualizar)">
                  <Input
                    type="password"
                    value={config.codigo_acesso ?? ''}
                    onChange={e => setConfigField('codigo_acesso', e.target.value)}
                    placeholder="gerado no Internet Banking"
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <Field label="Cooperativa (atualizar)">
                    <Input
                      value={config.cooperativa ?? ''}
                      onChange={e => setConfigField('cooperativa', e.target.value.replace(/\D/g, ''))}
                      placeholder="4 dígitos"
                      inputMode="numeric"
                      className="h-8 text-[12.5px] font-mono"
                    />
                  </Field>
                  <Field label="Posto (atualizar)">
                    <Input
                      value={config.posto ?? ''}
                      onChange={e => setConfigField('posto', e.target.value.replace(/\D/g, ''))}
                      placeholder="2 dígitos"
                      inputMode="numeric"
                      className="h-8 text-[12.5px] font-mono"
                    />
                  </Field>
                  <Field label="Código do beneficiário (atualizar)">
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
                  O aviso de pagamento só existe em produção: depois de salvar, o suporte do oimpresso o ativa.
                </div>
              </>}
              {d.key === 'asaas' && (
                <Field label="API Key (atualizar)">
                  <Input
                    type="password"
                    value={config.api_key ?? ''}
                    onChange={e => setConfigField('api_key', e.target.value)}
                    placeholder="$aact_••• (digite novo pra trocar)"
                    className="h-8 text-[11.5px] font-mono"
                  />
                </Field>
              )}
              {d.key === 'bcb_pix' && (
                <>
                  <div className="bg-primary/5 border border-primary/20 rounded p-3 text-[11px] text-primary mb-2 flex gap-2">
                    <Shield className="h-3.5 w-3.5 mt-0.5 shrink-0" />
                    <div><strong>Resolução BCB 380/2024:</strong> exige homologar antes o CNPJ que recebe e um certificado válido. O sandbox permite testar antes disso.</div>
                  </div>
                  <Field label="CNPJ recebedor (atualizar)">
                    <Input
                      value={config.cnpj_recebedor ?? ''}
                      onChange={e => setConfigField('cnpj_recebedor', e.target.value)}
                      placeholder="apenas números"
                      className="h-8 text-[12.5px] font-mono"
                    />
                  </Field>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <FileField
                      label="Certificado mTLS .crt (substituir)"
                      accept=".crt,.pem,.cer"
                      onFile={setCertFile}
                      selectedFileName={certFile?.name}
                    />
                    <FileField
                      label="Chave mTLS .key (substituir)"
                      accept=".key,.pem"
                      onFile={setKeyFile}
                      selectedFileName={keyFile?.name}
                    />
                  </div>
                  <Field label="Senha do certificado (atualizar)">
                    <Input
                      type="password"
                      value={certPassword}
                      onChange={e => setCertPassword(e.target.value)}
                      placeholder="••••••••••"
                      className="h-8 text-[12.5px] font-mono"
                    />
                  </Field>
                </>
              )}
              {d.key === 'pagarme' && (
                <>
                  <Field label="Secret Key (atualizar)">
                    <Input
                      type="password"
                      value={config.secret_key ?? ''}
                      onChange={e => setConfigField('secret_key', e.target.value)}
                      placeholder="sk_test_••• ou sk_live_••• (digite novo pra trocar)"
                      className="h-8 text-[11.5px] font-mono"
                    />
                  </Field>
                  <Field label="Webhook Secret (atualizar)">
                    <Input
                      type="password"
                      value={config.webhook_secret ?? ''}
                      onChange={e => setConfigField('webhook_secret', e.target.value)}
                      placeholder="whsec_••• (HMAC X-Hub-Signature-256)"
                      className="h-8 text-[11.5px] font-mono"
                    />
                  </Field>
                </>
              )}
            </div>
          )}

          {tab === 'webhook' && (
            <div className="space-y-3">
              <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium">Endereço do aviso de pagamento</div>
              {webhook ? (
                <>
                  <div className="flex items-center gap-2 bg-muted/40 border border-border rounded px-2.5 py-2">
                    <div className="font-mono text-[11.5px] flex-1 break-all text-foreground">{webhook.url}</div>
                    <Btn variant="outline" size="xs" onClick={() => void copiar(webhook.url, 'Endereço copiado')}><Copy className="h-3 w-3" />Copiar</Btn>
                  </div>
                  <div className="text-[10.5px] text-muted-foreground">
                    {webhook.ativado_pelo_suporte
                      ? <>O suporte do oimpresso ativa este aviso no {d.nome}: você não precisa colar o endereço no banco.</>
                      : <>Cole este endereço na área de webhooks do painel {d.nome}.</>}
                    {' '}Se o banco repetir um aviso, ele não conta duas vezes.
                  </div>
                </>
              ) : (
                <div className="bg-muted/40 border border-border rounded p-3 text-[11.5px] text-muted-foreground">
                  O {d.nome} não envia aviso de pagamento para o oimpresso.
                </div>
              )}

              {webhook?.campo_segredo && (
                <div className="pt-2">
                  <Field label={webhook.campo_segredo === 'webhook_token' ? 'Token de autenticação do webhook (atualizar)' : 'Segredo do webhook (atualizar)'}>
                    <Input
                      type="password"
                      autoComplete="new-password"
                      value={config[webhook.campo_segredo] ?? ''}
                      onChange={e => setConfigField(webhook.campo_segredo!, e.target.value)}
                      placeholder="•••••• (digite novo pra trocar)"
                      className="h-8 text-[11.5px] font-mono"
                    />
                  </Field>
                  <div className="mt-1.5 text-[10.5px] text-muted-foreground">
                    Precisa ser igual ao cadastrado no {d.nome}. Sem ele, os avisos são recusados. Clique em Salvar para gravar.
                  </div>
                </div>
              )}

              <div className="pt-3 border-t border-border">
                <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium mb-2">Eventos recebidos (últimos 50)</div>

                {webhookEventsLoading && (
                  <div className="bg-muted/40 border border-border rounded p-3 text-[11.5px] text-muted-foreground flex items-center gap-2">
                    <RefreshCw className="h-3 w-3 animate-spin" /> Carregando eventos…
                  </div>
                )}

                {webhookEventsError && (
                  <div className="bg-destructive-soft border border-destructive/20 rounded p-3 text-[11.5px] text-destructive-fg">
                    Erro ao carregar eventos: {webhookEventsError}
                  </div>
                )}

                {!webhookEventsLoading && !webhookEventsError && webhookEvents && webhookEvents.length === 0 && (
                  <div className="bg-muted/40 border border-border rounded p-4 text-center text-[11.5px] text-muted-foreground">
                    Nenhum evento recebido ainda. Quando o {d.nome} enviar webhook, aparecerá aqui.
                  </div>
                )}

                {!webhookEventsLoading && webhookEvents && webhookEvents.length > 0 && (
                  <ol className="space-y-1.5">
                    {webhookEvents.map((e) => (
                      <li key={e.id} className="bg-card border border-border rounded px-2.5 py-1.5 text-[11.5px]">
                        <div className="flex items-center gap-2">
                          <span className={cn(
                            'inline-flex items-center justify-center w-4 h-4 rounded-full text-white text-[9px] shrink-0',
                            e.processed_at && !e.error_message ? 'bg-success'
                              : e.error_message ? 'bg-destructive'
                              : 'bg-warning',
                          )} title={e.processed_at && !e.error_message ? 'Processado' : e.error_message ? 'Erro' : 'Pendente'}>
                            {e.processed_at && !e.error_message ? <Check className="h-2.5 w-2.5" /> : e.error_message ? <X className="h-2.5 w-2.5" /> : '·'}
                          </span>
                          <span className="font-mono text-foreground truncate flex-1">{e.evento ?? '(sem nome)'}</span>
                          {!e.signature_valid && (
                            <span className="text-[10px] bg-warning-soft text-warning-fg px-1 rounded shrink-0" title="HMAC signature inválida ou ausente">!HMAC</span>
                          )}
                          {e.cobranca_id && (
                            <span className="text-[10px] text-muted-foreground shrink-0 font-mono">cob #{e.cobranca_id}</span>
                          )}
                          <span className="text-[10px] text-muted-foreground tabular-nums shrink-0" title={e.when_iso}>{e.when}</span>
                        </div>
                        {e.error_message && (
                          <div className="mt-1 ml-6 text-[10.5px] text-destructive-fg truncate" title={e.error_message}>
                            {e.error_message}
                          </div>
                        )}
                      </li>
                    ))}
                  </ol>
                )}

              </div>
            </div>
          )}

          {tab === 'health' && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <KpiCard label="Último check" value={gateway.last_check ? gateway.last_check.slice(11, 16) : '—'} sub={gateway.last_check ? fmtDate(gateway.last_check.slice(0, 10)) : 'nunca testado'} icon={<RefreshCw className="h-3 w-3" />} />
                <KpiCard label="Latência" value={gateway.latencia ? `${gateway.latencia}ms` : '—'} sub={gateway.latencia && gateway.latencia > 500 ? 'acima do esperado (500 ms)' : 'dentro do esperado'} tone={gateway.latencia && gateway.latencia > 500 ? 'rose' : 'emerald'} icon={<Zap className="h-3 w-3" />} />
                <KpiCard label="Status" value={gateway.health} sub={gateway.warn || 'sem alertas'} tone={gateway.health === 'ok' ? 'emerald' : gateway.health === 'down' ? 'rose' : 'default'} icon={<Shield className="h-3 w-3" />} />
                {/* Onda 4e gap #3 (audit 2026-05-23): cota mensal — limite per banco fica em follow-up */}
                <KpiCard
                  label="Cota mês"
                  value={quotaLoading ? '…' : String(quota?.total ?? 0)}
                  sub={(() => {
                    if (quotaLoading) return 'carregando…';
                    if (!quota || quota.total === 0) return 'sem cobranças no mês';
                    const c = quota.counts;
                    const parts: string[] = [];
                    const boleto = c.boleto ?? 0;
                    const pix = (c.pix_cob ?? 0) + (c.pix_cobv ?? 0) + (c.pix_recv ?? 0);
                    const card = c.card ?? 0;
                    if (boleto) parts.push(`boleto: ${boleto}`);
                    if (pix) parts.push(`pix: ${pix}`);
                    if (card) parts.push(`card: ${card}`);
                    return parts.join(' · ') || '—';
                  })()}
                  tone="emerald"
                  icon={<Zap className="h-3 w-3" />}
                />
              </div>

              <Btn variant="outline" onClick={testar} disabled={testStatus === 'testando'}>
                {testStatus === 'testando' ? <RefreshCw className="h-3 w-3 animate-spin" /> : <Shield className="h-3 w-3" />}
                {testStatus === 'testando' ? 'Testando…' : 'Testar conexão agora'}
              </Btn>
              {testStatus === 'ok' && (
                <div className="bg-success-soft border border-success/20 rounded p-3 text-[11.5px] text-success-fg flex items-center gap-2">
                  <Check className="h-3.5 w-3.5" /><strong>Conexão OK</strong> · o banco respondeu
                </div>
              )}
              {testStatus === 'fail' && (
                <div className="bg-destructive-soft border border-destructive/20 rounded p-3 text-[11.5px] text-destructive-fg">
                  A conexão falhou. Confira as credenciais e tente de novo.
                </div>
              )}
            </div>
          )}

          {tab === 'historico' && (
            <div className="space-y-3">
              <div className="flex items-center gap-2 text-[10.5px] text-muted-foreground">
                <History className="h-3 w-3" />
                Últimas 50 mudanças: quem mudou o quê e quando. Senhas e chaves nunca aparecem aqui.
              </div>

              {historyLoading && (
                <div className="bg-muted/40 border border-border rounded p-3 text-[12px] text-muted-foreground flex items-center gap-2">
                  <RefreshCw className="h-3 w-3 animate-spin" /> Carregando histórico…
                </div>
              )}

              {historyError && (
                <div className="bg-destructive-soft border border-destructive/20 rounded p-3 text-[11.5px] text-destructive-fg">
                  Erro ao carregar histórico: {historyError}
                </div>
              )}

              {!historyLoading && !historyError && historyEntries && historyEntries.length === 0 && (
                <div className="bg-muted/40 border border-border rounded p-4 text-center text-[12px] text-muted-foreground">
                  Nenhuma mudança registrada ainda.
                </div>
              )}

              {!historyLoading && historyEntries && historyEntries.length > 0 && (
                <ol className="space-y-2">
                  {historyEntries.map((e) => (
                    <li key={e.id} className="bg-card border border-border rounded p-2.5 text-[12px]">
                      <div className="flex items-center gap-2">
                        <span className={cn(
                          'inline-flex items-center justify-center w-5 h-5 rounded-full text-white text-[10px]',
                          e.event === 'created' ? 'bg-success'
                            : e.event === 'deleted' ? 'bg-destructive'
                            : 'bg-muted-foreground',
                        )}>
                          {e.event === 'created' ? <Plus className="h-3 w-3" />
                            : e.event === 'deleted' ? <Minus className="h-3 w-3" />
                            : <RefreshCw className="h-3 w-3" />}
                        </span>
                        <span className="font-medium text-foreground">{e.who}</span>
                        <span className="text-muted-foreground">{e.action}</span>
                        <span className="ml-auto text-[10.5px] text-muted-foreground tabular-nums" title={e.when_iso}>{e.when}</span>
                      </div>
                      {e.diff && (
                        <div className="mt-1.5 ml-7 text-[11px] text-muted-foreground font-mono">
                          <span className="text-muted-foreground">{e.diff.field}:</span>{' '}
                          <span className="bg-destructive-soft text-destructive-fg px-1 rounded">{e.diff.from === null || e.diff.from === '' ? '∅' : String(e.diff.from)}</span>
                          {' → '}
                          <span className="bg-success-soft text-success-fg px-1 rounded">{e.diff.to === null || e.diff.to === '' ? '∅' : String(e.diff.to)}</span>
                        </div>
                      )}
                    </li>
                  ))}
                </ol>
              )}
            </div>
          )}
        </div>

        <div className="border-t border-border p-3 bg-muted/40">
          {confirmDelete ? (
            <div className="flex items-center gap-2">
              <div className="text-[11.5px] text-destructive flex-1">
                <strong>Excluir credencial #{gateway.id}?</strong> O certificado e a chave também são apagados. As cobranças já emitidas continuam no histórico.
              </div>
              <Btn variant="outline" onClick={() => setConfirmDelete(false)} disabled={deleting}>Não</Btn>
              <button
                onClick={handleDelete}
                disabled={deleting}
                className="inline-flex items-center gap-1.5 h-8 px-3 rounded text-[12px] font-medium bg-destructive text-destructive-foreground hover:bg-destructive/90 disabled:opacity-60"
              >
                <Trash2 className="h-3 w-3" />{deleting ? 'Excluindo…' : 'Sim, excluir'}
              </button>
            </div>
          ) : (
            <div className="flex items-center gap-2">
              {saveError ? (
                <div className="text-[11px] text-destructive flex-1 truncate">{saveError}</div>
              ) : (
                <div className="text-[11px] text-muted-foreground flex-1">Apenas campos preenchidos são atualizados.</div>
              )}
              <button
                onClick={() => setConfirmDelete(true)}
                disabled={saving || deleting}
                className="inline-flex items-center gap-1.5 h-8 px-2.5 rounded text-[11.5px] text-destructive hover:bg-destructive-soft disabled:opacity-50"
                title="Excluir credencial"
              >
                <Trash2 className="h-3 w-3" />Excluir
              </button>
              <Btn variant="outline" onClick={onClose} disabled={saving}>Cancelar</Btn>
              <Btn variant="primary" onClick={handleSave} disabled={saving}>
                {saving ? 'Salvando…' : 'Salvar'}
              </Btn>
            </div>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
}
