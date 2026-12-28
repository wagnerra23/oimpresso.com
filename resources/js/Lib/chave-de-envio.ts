/**
 * Chave única de um envio de dinheiro (Financeiro ADR tech/0001): a tela gera ao abrir a baixa e o
 * servidor grava uma vez só por chave. `randomUUID` não existe em página http, daí o plano B.
 */
export function novaChaveDeEnvio(): string {
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
  const b = crypto.getRandomValues(new Uint8Array(16));
  b[6] = (b[6]! & 0x0f) | 0x40;
  b[8] = (b[8]! & 0x3f) | 0x80;
  const h = Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}
