// FolhaParaImprimir — a cópia que vai para o papel, filha direta do <body>.
//
// O resumo, o recibo de 80mm e o orçamento A4 abrem dentro da tela (gaveta ou página da venda). As regras de
// impressão escondem os filhos do <body>; escondido o pai, a folha some junto e o papel sai em branco (UC-VSHOW-42).
// Aqui a folha é filha do <body>: na tela não aparece, no papel é a única que aparece. Regras em sells-kb975-print.css.

import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';

/** `bobina` = o papel escolhido na impressora térmica; `a4` = folha A4 com margem. */
export default function FolhaParaImprimir({ papel, children }: { papel: 'bobina' | 'a4'; children: ReactNode }) {
  return createPortal(
    <div className={`vd-folha vd-folha--${papel} sells-cowork`} aria-hidden="true">
      {children}
    </div>,
    document.body,
  );
}
