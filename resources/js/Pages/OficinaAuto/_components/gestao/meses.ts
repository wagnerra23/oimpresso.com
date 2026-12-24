const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
/** Os seis últimos meses, do atual para trás. */
export function mesesAte(hoje: string): Array<{ valor: string; nome: string }> {
  const [a = 0, m = 1] = hoje.split('-').map(Number);
  return Array.from({ length: 6 }, (_, i) => {
    const total = a * 12 + (m - 1) - i;
    const mes = total % 12;
    return { valor: `${Math.floor(total / 12)}-${String(mes + 1).padStart(2, '0')}`, nome: `${MESES[mes]} de ${Math.floor(total / 12)}` };
  });
}
