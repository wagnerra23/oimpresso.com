// FinTroubleshooter — Cowork KB-9.75 Financeiro Onda 7b
// (dialog modal árvore de decisão pra divergências comuns).
//
// Refs:
//  - prototipo-ui/cowork/Wagner/financeiro-output.jsx FIN_TROUBLES + FinTroubleButton
//
// 4 troubleshooters canônicos:
//   1. Saldo do extrato não bate com o caixa (conciliação)
//   2. Cliente pagou o mesmo boleto 2 vezes (boleto)
//   3. Fornecedor cobrou diferente do pedido (compras)
//   4. Rejeição da SEFAZ chegou no Financeiro (fiscal)
//
// Pure compute, sem backend, sem LLM. Wagner regra Tier 0 multi-tenant safe
// (não toca queries Eloquent, só renderiza guia).

import { useState, useEffect, useMemo, useCallback, type ReactNode } from 'react';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/Components/ui/dialog';

type TroubleHue = 25 | 60 | 145 | 240;

interface Fix {
  fix: string;
}

interface StepNode {
  q: string;
  yes: Fix | number; // number = índice do próximo step
  no: Fix | number;
}

export interface TroubleTree {
  id: string;
  title: string;
  equip: string;
  hue: TroubleHue;
  when: string;
  steps: StepNode[];
}

// Árvores de decisão (baseadas no protótipo Cowork). Texto revisado em 2026-12-11 para o
// dono da loja: sem marcador de valor redigido, sem nome de pessoa do time, sem termo de
// sistema (paid_at, payable, OFX, drawer) e sem apontar para botão que a tela não tem.
export const FIN_TROUBLES: TroubleTree[] = [
  {
    id: 'tr-extrato-nao-bate',
    title: 'Saldo do extrato não bate com o caixa',
    equip: 'conciliação',
    hue: 25,
    when: 'fim do dia · diferença entre o extrato do banco e o sistema',
    steps: [
      {
        q: 'A diferença é de poucos centavos?',
        yes: { fix: 'Pode ser arredondamento do banco. Anote a diferença numa observação do lançamento e siga.' },
        no: 1,
      },
      {
        q: 'Algum cliente pagou hoje e o título ainda aparece em aberto?',
        yes: { fix: 'O pagamento entrou no banco mas não foi registrado no sistema. Abra o título e use Recebi para registrar o recebimento com a data e a conta certas.' },
        no: 2,
      },
      {
        q: 'Houve retirada ou reforço de dinheiro no caixa hoje?',
        yes: { fix: 'Confira se a retirada foi lançada como saída e o reforço como entrada no caixa do dia. Se faltar algum, lance com a data correta e o motivo.' },
        no: 3,
      },
      {
        q: 'Algum cliente pagou numa conta que não é a da empresa?',
        yes: { fix: 'Dinheiro em conta pessoal não aparece no extrato da empresa. Combine com o cliente o pagamento na conta da empresa ou registre a entrada conforme a orientação do seu contador.' },
        no: { fix: 'Compare os últimos três dias do extrato com os lançamentos, linha por linha. Se a diferença continuar, fale com o seu contador.' },
      },
    ],
  },
  {
    id: 'tr-boleto-pago-2x',
    title: 'Cliente pagou o mesmo boleto 2 vezes',
    equip: 'boleto',
    hue: 240,
    when: 'cliente avisou que pagou em dobro',
    steps: [
      {
        q: 'Os dois pagamentos aparecem no extrato do banco?',
        yes: 1,
        no: { fix: 'Só um pagamento entrou. O banco do cliente pode ter devolvido o segundo sozinho. Peça o comprovante e confira de novo no dia seguinte.' },
      },
      {
        q: 'O cliente prefere deixar como crédito para a próxima compra?',
        yes: { fix: 'Registre o valor a mais como crédito do cliente e desconte na próxima compra. Não precisa emitir nota nova.' },
        no: 2,
      },
      {
        q: 'O banco permite devolver o pagamento pelo próprio boleto?',
        yes: { fix: 'Peça a devolução pelo seu banco. A nota fiscal original continua correta.' },
        no: { fix: 'Devolva o valor a mais por Pix ou transferência e anote nos comentários do título: "Devolução por pagamento em dobro".' },
      },
    ],
  },
  {
    id: 'tr-fornecedor-cobrou-errado',
    title: 'Fornecedor cobrou diferente do pedido',
    equip: 'compras',
    hue: 60,
    when: 'nota chegou com valor diferente do combinado',
    steps: [
      {
        q: 'A diferença é pequena (menos de 5% do pedido)?',
        yes: { fix: 'Variação comum de preço de material. Lance a conta a pagar normalmente e anote a diferença. Se acontecer sempre com o mesmo fornecedor, renegocie.' },
        no: 1,
      },
      {
        q: 'Veio quantidade ou produto que não foi combinado?',
        yes: { fix: 'Não dê entrada na nota. Peça ao fornecedor uma nota de devolução da diferença ou uma nota nova correta. Só pague depois de resolver.' },
        no: 2,
      },
      {
        q: 'Veio frete ou imposto que não estava no orçamento?',
        yes: { fix: 'Confira o pedido de compra. Se o frete era por sua conta, ele é pago à parte. Se não estava combinado, converse com o fornecedor antes de pagar.' },
        no: { fix: 'Diferença sem explicação. Peça esclarecimento ao fornecedor por e-mail e só pague depois da resposta.' },
      },
    ],
  },
  {
    id: 'tr-nfe-rejeitada-fin',
    title: 'Nota fiscal rejeitada pela SEFAZ',
    equip: 'fiscal',
    hue: 25,
    when: 'venda lançada, mas a nota não foi autorizada',
    steps: [
      {
        q: 'Você já abriu a venda para ver o motivo da rejeição?',
        yes: 1,
        no: { fix: 'Abra a venda de origem. Na parte da nota fiscal aparece o motivo informado pela SEFAZ.' },
      },
      {
        q: 'O motivo é nota em duplicidade ou inscrição estadual inválida?',
        yes: { fix: 'São os casos mais comuns. Corrija o dado na venda (ou no cadastro do cliente) e emita a nota de novo.' },
        no: 2,
      },
      {
        q: 'O cliente já pagou?',
        yes: { fix: 'O pagamento continua valendo. Corrija e emita a nota o quanto antes, e só faça a conferência com o banco depois que a nota estiver autorizada.' },
        no: { fix: 'Sem pressa. Corrija a venda e emita a nota de novo. O título segue em aberto até o pagamento.' },
      },
    ],
  },
];

/** Tom de cada guia pelos tokens do DS, com par claro e escuro. */
const TOM: Record<TroubleHue, string> = {
  25: 'var(--color-destructive-fg)',
  60: 'var(--color-warning-fg)',
  145: 'var(--color-success-fg)',
  240: 'var(--color-info-fg)',
};

interface FinTroubleshooterDialogProps {
  open: boolean;
  onClose: () => void;
  suggestedId?: string | null;
}

export function FinTroubleshooterDialog({ open, onClose, suggestedId = null }: FinTroubleshooterDialogProps) {
  const [activeId, setActiveId] = useState<string | null>(null);
  const [stepIdx, setStepIdx] = useState(0);
  const [resolution, setResolution] = useState<string | null>(null);

  const active = useMemo(() => FIN_TROUBLES.find((t) => t.id === activeId), [activeId]);

  // Sugere automaticamente quando abre com suggestedId
  useEffect(() => {
    if (open && suggestedId) {
      setActiveId(suggestedId);
      setStepIdx(0);
      setResolution(null);
    }
    if (!open) {
      setActiveId(null);
      setStepIdx(0);
      setResolution(null);
    }
  }, [open, suggestedId]);

  const handleAnswer = useCallback((answer: 'yes' | 'no') => {
    if (!active) return;
    const step = active.steps[stepIdx];
    const next = answer === 'yes' ? step.yes : step.no;
    if (typeof next === 'number') {
      setStepIdx(next);
    } else {
      setResolution(next.fix);
    }
  }, [active, stepIdx]);

  const handleRestart = useCallback(() => {
    setStepIdx(0);
    setResolution(null);
  }, []);

  const handleBackToList = useCallback(() => {
    setActiveId(null);
    setStepIdx(0);
    setResolution(null);
  }, []);

  return (
    // Dialog do DS: aberto de dentro da gaveta do título, ele assume clique, foco e leitor de tela.
    // Como <div> solta na página, ficava atrás do véu da gaveta e nenhum clique chegava nela.
    <Dialog open={open} onOpenChange={(o) => { if (!o) onClose(); }}>
      <DialogContent
        showCloseButton={false}
        className="fin-cowork fin-trouble-dialog"
        // O Esc fecha só esta janela, e as teclas dela não acionam os atalhos da tela
        // (Espaço e R abririam a baixa do título selecionado por baixo).
        onEscapeKeyDown={(e) => e.stopImmediatePropagation()}
        onKeyDown={(e) => e.stopPropagation()}
      >
        <div className="fin-curadoria">
        <header className="fin-trouble-h">
          <div>
            <DialogTitle asChild><h2>? Resolver problemas comuns</h2></DialogTitle>
            <DialogDescription asChild><small>4 guias passo a passo</small></DialogDescription>
          </div>
          <DialogClose className="fin-trouble-x" aria-label="Fechar">×</DialogClose>
        </header>

        {!active && (
          <div className="fin-trouble-list">
            {FIN_TROUBLES.map((t) => (
              <button
                key={t.id}
                type="button"
                className="fin-trouble-card"
                style={{ '--tr-tom': TOM[t.hue] } as React.CSSProperties}
                onClick={() => { setActiveId(t.id); setStepIdx(0); setResolution(null); }}
              >
                <div className="fin-trouble-card-h">
                  <span className="fin-trouble-card-equip">{t.equip}</span>
                  <h3>{t.title}</h3>
                </div>
                <small>{t.when}</small>
                <span className="fin-trouble-card-arrow" aria-hidden="true">→</span>
              </button>
            ))}
          </div>
        )}

        {active && !resolution && (
          <div className="fin-trouble-flow">
            <div className="fin-trouble-flow-h">
              <button type="button" className="fin-trouble-back" onClick={handleBackToList}>← Voltar</button>
              <h3 style={{ '--tr-tom': TOM[active.hue] } as React.CSSProperties}>{active.title}</h3>
              <small>Passo {stepIdx + 1} de {active.steps.length}</small>
            </div>
            <div className="fin-trouble-step">
              <p className="fin-trouble-q">{active.steps[stepIdx].q}</p>
              <div className="fin-trouble-answers">
                <button type="button" className="fin-trouble-answer yes" onClick={() => handleAnswer('yes')}>Sim</button>
                <button type="button" className="fin-trouble-answer no" onClick={() => handleAnswer('no')}>Não</button>
              </div>
            </div>
          </div>
        )}

        {active && resolution && (
          <div className="fin-trouble-resolution">
            <div className="fin-trouble-flow-h">
              <button type="button" className="fin-trouble-back" onClick={handleBackToList}>← Lista</button>
              <h3 style={{ '--tr-tom': TOM[active.hue] } as React.CSSProperties}>{active.title}</h3>
            </div>
            <div className="fin-trouble-fix">
              <span className="fin-trouble-fix-ic" style={{ '--tr-tom': TOM[active.hue] } as React.CSSProperties}>✓</span>
              <p>{resolution}</p>
            </div>
            <div className="fin-trouble-footer">
              <button type="button" className="fin-trouble-restart" onClick={handleRestart}>↻ Refazer este fluxo</button>
              <button type="button" className="fin-trouble-back" onClick={handleBackToList}>← Outro problema</button>
            </div>
          </div>
        )}
        </div>
      </DialogContent>
    </Dialog>
  );
}

/** Botão "? Resolver" pra pôr no footer ou drawer. */
interface FinTroubleButtonProps {
  onClick: () => void;
  label?: string;
}
export function FinTroubleButton({ onClick, label = '? Resolver' }: FinTroubleButtonProps): ReactNode {
  return (
    <button
      type="button"
      className="fin-trouble-trigger"
      onClick={onClick}
      title={`Guias passo a passo para ${FIN_TROUBLES.length} problemas comuns`}
    >
      {label}
      <span className="fin-trouble-count">{FIN_TROUBLES.length}</span>
    </button>
  );
}

export default FinTroubleshooterDialog;
