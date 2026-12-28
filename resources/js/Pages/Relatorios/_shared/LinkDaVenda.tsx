// Número da venda que abre a venda, como na versão clássica (lá, numa janela por cima do relatório).
export function LinkDaVenda({ id, numero }: { id?: number; numero: string }) {
  if (!id) return <>{numero}</>;
  return <a href={`/sells/${id}`} className="text-primary underline-offset-2 hover:underline" title={`Abrir a venda ${numero}`}>{numero}</a>;
}
