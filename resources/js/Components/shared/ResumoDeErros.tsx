// Compartilhado: Oficina (OS, veículos) e Repair (configurações) consomem — ≥2 módulos.
// Resumo dos erros que o servidor devolveu, no topo do formulário. Cada item é um link que leva
// ao campo. Os erros por campo continuam ao lado de cada input: o resumo existe para o leitor de
// tela (role=alert anuncia de uma vez) e para quem salvou com o campo errado fora da vista.
interface Props {
  erros: Record<string, string | undefined>;
  /** Nome legível de cada campo, na ordem do formulário. Campo fora do mapa sai com o texto do erro só. */
  rotulos: Record<string, string>;
  /** Prefixo do id do campo no DOM (o `id` do input é `${prefixo}${chave}`). */
  prefixoId?: string;
}

export function ResumoDeErros({ erros, rotulos, prefixoId = '' }: Props) {
  const chaves = Object.keys(erros).filter((k) => erros[k]);
  if (chaves.length === 0) return null;
  const ordem = Object.keys(rotulos);
  chaves.sort((a, b) => {
    const ia = ordem.indexOf(a);
    const ib = ordem.indexOf(b);
    return (ia === -1 ? 999 : ia) - (ib === -1 ? 999 : ib);
  });

  return (
    <div
      role="alert"
      data-testid="resumo-de-erros"
      className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
    >
      <p className="font-medium">
        {chaves.length === 1 ? 'Corrija 1 campo para salvar:' : `Corrija ${chaves.length} campos para salvar:`}
      </p>
      <ul className="mt-1 list-disc pl-5">
        {chaves.map((k) => (
          <li key={k}>
            <a
              href={`#${prefixoId}${k}`}
              className="underline underline-offset-2"
              onClick={(e) => {
                const alvo = document.getElementById(`${prefixoId}${k}`);
                if (!alvo) return;
                e.preventDefault();
                alvo.scrollIntoView({ behavior: 'smooth', block: 'center' });
                alvo.focus();
              }}
            >
              {rotulos[k] ? `${rotulos[k]}: ` : ''}
              {erros[k]}
            </a>
          </li>
        ))}
      </ul>
    </div>
  );
}
