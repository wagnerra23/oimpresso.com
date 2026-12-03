/** Breadcrumb do AppShellV2: Associação › <tela> [› <item>]. */
export function trilhaAssociacao(tela: string, href?: string, item?: string): Array<{ label: string; href?: string }> {
  const trilha: Array<{ label: string; href?: string }> = [{ label: 'Associação', href: '/associacoes' }];
  trilha.push(item ? { label: tela, href } : { label: tela });
  if (item) trilha.push({ label: item });
  return trilha;
}
