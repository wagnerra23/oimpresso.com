/** Breadcrumb do AppShellV2: Captação › <tela> [› <item>]. */
export function trilhaCaptacao(tela: string, href?: string, item?: string): Array<{ label: string; href?: string }> {
  const trilha: Array<{ label: string; href?: string }> = [{ label: 'Captação', href: '/captacao/projetos' }];
  trilha.push(item ? { label: tela, href } : { label: tela });
  if (item) trilha.push({ label: item });
  return trilha;
}
