const FAQ = [
  {
    q: 'Posso ver funcionando antes de contratar?',
    a: 'Pode. A demonstração dura 30 minutos e pode partir de um orçamento seu.',
  },
  {
    q: 'Como funciona o contrato?',
    a: 'São 12 meses, com reajuste anual pelo IPCA. A implantação é cobrada à parte e vem descrita na proposta.',
  },
  {
    q: 'O que levar para a demonstração?',
    a: 'Escolha um pedido do dia a dia. Para uma lona, traga as medidas, o material e o acabamento. Não precisamos dos dados do cliente.',
  },
];

export default function PricingFaq() {
  return (
    <section className="py-16 sm:py-20">
      <div className="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
        <div className="text-center">
          <p className="text-sm font-medium text-primary">Antes de você perguntar</p>
          <h2 className="mt-4 text-4xl font-semibold tracking-tight text-foreground sm:text-5xl">
            Dúvidas frequentes
          </h2>
        </div>

        <dl className="mt-12 divide-y divide-border border-y border-border">
          {FAQ.map((item) => (
            <details
              key={item.q}
              className="group py-5"
            >
              <summary className="flex cursor-pointer list-none items-center justify-between gap-4 text-left">
                <dt className="text-base font-semibold text-foreground sm:text-lg">{item.q}</dt>
                <span
                  aria-hidden
                  className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-border bg-background transition-transform group-open:rotate-45"
                >
                  <svg viewBox="0 0 24 24" className="h-3.5 w-3.5" fill="currentColor">
                    <path d="M11 5h2v14h-2z M5 11h14v2H5z" />
                  </svg>
                </span>
              </summary>
              <dd className="mt-3 max-w-2xl text-base leading-relaxed text-muted-foreground">
                {item.a}
              </dd>
            </details>
          ))}
        </dl>
      </div>
    </section>
  );
}
