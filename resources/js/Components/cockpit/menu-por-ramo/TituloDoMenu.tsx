// Título da tela que monta o próprio cabeçalho (Fabricação, Fiscal, Configurações): com o menu por ramo, os nomes em que a
// pessoa clicou; sem ele, o de sempre. Quem usa o `PageHeader` já ganha isso dele.
import { useTituloDaTela } from './menu';

export default function TituloDoMenu({ title }: { title: string }) {
  const doMenu = useTituloDaTela(title);
  return <>{doMenu.title}{doMenu.suffix && <span className="text-muted-foreground">{doMenu.suffix}</span>}</>;
}
