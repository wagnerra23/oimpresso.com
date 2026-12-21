// Link do WhatsApp com mensagem pronta para o cliente.
// Nasceu para o orçamento da Comunicação Visual (UC-CVCLI-03) e veio para Lib/ em 2026-12-18, quando a
// gaveta da NF-e passou a avisar o cliente de nota denegada (UC-FNFE-95).
//
// Sem cliente, ou cliente sem celular válido, o link abre sem número (`wa.me/?text=`) e o vendedor
// escolhe o contato no WhatsApp dele, como era antes de 2026-12-06. Com celular, abre direto na
// conversa do cliente.

/**
 * Celular do cadastro → número no formato do wa.me (só dígitos, com DDI).
 * Aceita "(48) 99999-0000", "+55 48 99999-0000", "5548999990000". Número brasileiro de 10 ou 11
 * dígitos ganha o 55 na frente. Menos de 10 dígitos não é número que o WhatsApp abra: devolve null.
 */
export function numeroWhatsApp(celular: string | null | undefined): string | null {
  const digitos = (celular ?? '').replace(/\D/g, '').replace(/^0+/, '');
  if (digitos.length < 10) return null;
  if (digitos.length <= 11) return `55${digitos}`;
  return digitos;
}

export function linkWhatsApp(celular: string | null | undefined, texto: string): string {
  const numero = numeroWhatsApp(celular);
  return `https://wa.me/${numero ?? ''}?text=${encodeURIComponent(texto)}`;
}
