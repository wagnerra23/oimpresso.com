// A linha discreta do cartão quando o texto já veio ajustado ao jeito do dono (onda C, US-FORJA-016).
// O texto continua todo visível e editável acima; esta linha só conta o que o gerente já ajustou.

import { Text } from '@/Components/layout';

function lista(itens: string[]): string {
  if (itens.length <= 1) return itens[0] ?? '';
  return `${itens.slice(0, -1).join(', ')} e ${itens[itens.length - 1]}`;
}

export default function JeitoNoCartao({ jeito }: { jeito?: string[] | null }) {
  if (!jeito || jeito.length === 0) return null;
  return (
    <Text as="p" size="xs" tone="muted" data-contract="jeito-no-cartao">
      Escrito do seu jeito ({lista(jeito)}).
    </Text>
  );
}
