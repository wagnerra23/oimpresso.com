const FAQ = [
  {
    q: 'Posso ver funcionando antes de contratar?',
    a: 'Pode. A demonstração dura 30 minutos e, depois dela, refazemos três orçamentos seus para você comparar.',
  },
  {
    q: 'Como funciona o contrato?',
    a: 'São 12 meses, com reajuste anual pelo IPCA. A implantação é cobrada à parte e vem descrita na proposta.',
  },
  {
    q: 'A nota fiscal está incluída?',
    a: 'Os dois planos preveem nota fiscal, mas ela só é liberada depois da primeira nota autorizada com o seu certificado. Até lá, você continua emitindo onde emite hoje.',
  },
  {
    q: 'Boleto e Pix estão incluídos?',
    a: 'No Profissional. Eles entram depois que a credencial do seu banco é cadastrada e a primeira cobrança é conferida.',
  },
  {
    q: 'Vocês trazem meus cadastros?',
    a: 'Sim. Clientes e produtos entram por planilha durante a implantação, e cadastramos os seus materiais com você.',
  },
];

export default function PricingFaq() {
  return (
    <section className="py-16 sm:py-20">
      <div className="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
        <div className="text-center">
          <span className="text-xs font-semibold uppercase tracking-wider text-primary">
            Antes de você perguntar
          </span>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-foreground sm:text-4xl">
            Dúvidas frequentes
          </h2>
        </div>

        <dl className="mt-12 space-y-3">
          {FAQ.map((item) => (
            <details
              key={item.q}
              className="group rounded-xl border border-border bg-card p-5 transition-colors open:border-primary/40 open:bg-primary/[0.02]"
            >
              <summary className="flex cursor-pointer list-none items-center justify-between gap-4 text-left">
                <dt className="text-sm font-semibold text-foreground sm:text-base">{item.q}</dt>
                <span
                  aria-hidden
                  className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-border bg-background transition-transform group-open:rotate-45"
                >
                  <svg viewBox="0 0 24 24" className="h-3.5 w-3.5" fill="currentColor">
                    <path d="M11 5h2v14h-2z M5 11h14v2H5z" />
                  </svg>
                </span>
              </summary>
              <dd className="mt-3 text-sm leading-relaxed text-muted-foreground sm:text-base">
                {item.a}
              </dd>
            </details>
          ))}
        </dl>
      </div>
    </section>
  );
}
