// Rótulos PT-BR dos códigos de canal — a lista e o detalhe mostravam os códigos crus
// (whatsapp_meta, healthy, active…). Um lugar só para as duas telas não divergirem.

export type SaudeCanal = 'healthy' | 'degraded' | 'disconnected' | 'banned' | 'never_checked';

const TIPO_LABEL: Record<string, string> = {
  whatsapp_meta: 'WhatsApp · Meta Cloud (oficial)',
  whatsapp_zapi: 'WhatsApp · Z-API',
  whatsapp_baileys: 'WhatsApp · Baileys (não-oficial)',
  whatsapp_whatsmeow: 'WhatsApp · Whatsmeow (não-oficial)',
  email_imap: 'E-mail',
};

const SAUDE_LABEL: Record<SaudeCanal, string> = {
  healthy: 'Conectado',
  degraded: 'Instável',
  disconnected: 'Desconectado',
  banned: 'Número bloqueado pela Meta',
  never_checked: 'Configuração pendente',
};

const STATUS_LABEL: Record<string, string> = {
  active: 'ativo',
  inactive: 'inativo',
  setup: 'em configuração',
  disconnected: 'desconectado',
  banned: 'bloqueado',
};

export function tipoLegivel(type: string): string {
  return TIPO_LABEL[type] ?? type;
}

export function saudeLegivel(h: string): string {
  return SAUDE_LABEL[h as SaudeCanal] ?? h;
}

export function statusLegivel(s: string): string {
  return STATUS_LABEL[s] ?? s;
}
