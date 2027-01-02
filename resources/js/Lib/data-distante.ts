// "02/01/2026" digitado em janeiro de 2027 passava calado. Quem salva é perguntado quando a data está longe; nada é barrado.

/** Dias de folga: lançar o mês atrasado e marcar a entrega do mês que vem são do dia a dia. */
const PARA_TRAS = 90;
const PARA_FRENTE = 30;

function ler(valor: string): Date | null {
  const br = /^(\d{2})\/(\d{2})\/(\d{4})/.exec(valor);
  const iso = /^(\d{4})-(\d{2})-(\d{2})/.exec(valor);
  const [a, m, d] = br ? [br[3], br[2], br[1]] : iso ? [iso[1], iso[2], iso[3]] : [];
  if (!a) return null;
  const data = new Date(Number(a), Number(m) - 1, Number(d));
  data.setFullYear(Number(a)); // 0026 não vira 1926
  return data;
}

/** "02/01/2026, há 12 meses"; nulo quando a data é próxima, vazia ou ilegível. Aceita dd/mm/aaaa e aaaa-mm-dd, com ou sem hora. */
export function dataDistante(valor: string | null | undefined, agora = new Date()): string | null {
  const data = ler(valor ?? '');
  if (data === null) return null;
  const hoje = new Date(agora.getFullYear(), agora.getMonth(), agora.getDate());
  const dias = Math.round((data.getTime() - hoje.getTime()) / 86_400_000);
  if (dias >= -PARA_TRAS && dias <= PARA_FRENTE) return null;
  const meses = Math.max(1, Math.round(Math.abs(dias) / 30.4));
  const quanto = meses < 24 ? `${meses} ${meses === 1 ? 'mês' : 'meses'}` : `${Math.round(meses / 12)} anos`;
  const escrita = [data.getDate(), data.getMonth() + 1].map((n) => String(n).padStart(2, '0')).join('/') + '/' + String(data.getFullYear()).padStart(4, '0');
  return `${escrita}, ${dias < 0 ? 'há' : 'daqui a'} ${quanto}`;
}

/** O pedido de confirmação para o `useConfirmarAcao`, ou nulo quando não há o que perguntar. */
export function perguntaDaData(oQue: string, valor: string | null | undefined, onConfirmar: () => void) {
  const distante = dataDistante(valor);
  return distante === null ? null : { titulo: 'Confira a data', descricao: `A data ${oQue} é ${distante}. Se for isso mesmo, pode salvar.`, rotuloConfirmar: 'Está certa, salvar', onConfirmar };
}
