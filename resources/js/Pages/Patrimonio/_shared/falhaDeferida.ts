// Falha da carga DEFERIDA — promovida para o Design System em 2026-12-10.
//
// A lógica que nasceu aqui (UC-ALOC-09, UC-BENS-15, UC-CFG-06; medida em produção em 2026-11-06)
// agora mora em `Components/shared/DeferredComErro.tsx`, junto do componente que a usa em telas
// novas. Este arquivo só reexporta, para as telas do Patrimônio e os charters/casos que citam
// `_shared/falhaDeferida.ts` seguirem válidos sem uma segunda cópia (catraca `reuse:duplicates`).
//
// Diferenças em relação à versão daqui, todas a favor de quem opera: visita cancelada ou
// interrompida não conta como falha; se a prop chega por outro caminho, o erro some; e ao clicar
// em "Tentar de novo" o esqueleto volta enquanto a nova tentativa corre.

export { useFalhaDeferida, type FalhaDeferida } from '@/Components/shared/useFalhaDeferida';
