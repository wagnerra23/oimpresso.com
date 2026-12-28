// gateway-shared.ts — types + tokens specific to Settings/PaymentGateways
// Reusa DRIVERS/Account/GatewayKey de Financeiro/Cobranca/_lib/cobranca-shared.
export {
  DRIVERS, TIPOS, brl, fmtDate, fmtDateRel, cn, lsGet, lsSet, copiar,
} from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';
export type {
  Account, DriverToken, GatewayKey, Gateway as CobrancaGateway,
} from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';

export type HealthStatus = 'ok' | 'degraded' | 'down';

// Vem do servidor (Services/Webhook/EnderecoWebhook.php); nunca traz o valor do segredo.
export interface WebhookDoGateway {
  url: string;
  campo_segredo: 'webhook_secret' | 'webhook_token' | null;
  ativado_pelo_suporte: boolean;
}

export interface SettingsGateway {
  id: number;
  driver: string;
  nome: string;
  ambiente: 'sandbox' | 'production';
  ativo: boolean;
  account_id: number | null;
  last_check: string | null;
  health: HealthStatus;
  latencia: number | null;
  created_at: string | null;
  warn: string | null;
  webhook?: WebhookDoGateway | null;
}

export interface SettingsKpis {
  ativos: number;
  total: number;
  fail: number;
  cobs_hoje: number;
}

export const HEALTH_STYLES: Record<HealthStatus, { bg: string; fg: string; dot: string; label: string }> = {
  ok:       { bg: 'bg-success-soft', fg: 'text-success-fg', dot: 'bg-success', label: 'OK' },
  degraded: { bg: 'bg-warning-soft',   fg: 'text-warning-fg',   dot: 'bg-warning',   label: 'Degradado' },
  down:     { bg: 'bg-destructive-soft',    fg: 'text-destructive-fg',    dot: 'bg-destructive',    label: 'Fora do ar' },
};

// LS namespace Settings
export const LS_PREFIX_SETTINGS = 'oimpresso.settings.gateways.';
export function lsGetSettings<T>(key: string, def: T): T {
  try {
    const v = localStorage.getItem(LS_PREFIX_SETTINGS + key);
    return v == null ? def : (JSON.parse(v) as T);
  } catch {
    return def;
  }
}
export function lsSetSettings(key: string, value: unknown): void {
  try {
    localStorage.setItem(LS_PREFIX_SETTINGS + key, JSON.stringify(value));
  } catch { /* noop */ }
}
