// Código curto do cartão para o WhatsApp do dono (US-FORJA-014, UC-MOTOR-386). Responder o código,
// do celular do dono, aprova este cartão pelo mesmo caminho da tela (uma vez, por pouco tempo, só
// com o texto que está aqui). Cobrança e pagamento só se aprovam pelo link ou nesta tela; o código
// deles serve para desfazer. Sem código (avisos no WhatsApp desligados), nada aparece.

import type { Cartao } from './tipos';

type Props = { codigo: Cartao['codigo']; celular?: boolean };

export default function CodigoNoWhatsapp({ codigo, celular = false }: Props) {
  if (!codigo || !codigo.codigo) return null;
  const tamanho = celular ? 'text-sm' : 'text-xs';

  return (
    <p data-contract="codigo-no-whatsapp" className={`${tamanho} text-muted-foreground`}>
      {codigo.so_link ? (
        <>
          Cobrança e pagamento se aprovam só pelo link ou nesta tela. Para desfazer pelo WhatsApp, responda{' '}
          <span className="font-mono font-semibold text-foreground">desfaz {codigo.codigo}</span>.
        </>
      ) : (
        <>
          Responda <span className="font-mono font-semibold text-foreground">{codigo.codigo}</span> no WhatsApp para
          aprovar.
        </>
      )}
    </p>
  );
}
