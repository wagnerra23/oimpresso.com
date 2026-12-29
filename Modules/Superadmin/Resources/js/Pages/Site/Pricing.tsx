import type { ReactNode } from 'react';
import SiteLayout from '@/Layouts/SiteLayout';
import { Button } from '@/Components/ui/button';
import PricingTiers from '@/Components/Site/PricingTiers';
import PricingFaq from '@/Components/Site/PricingFaq';
import { Headset, FileText, PackageCheck } from 'lucide-react';

interface SitePricingProps {
  packages?: any[] | null;
  permissions?: Record<string, string> | null;
}

function SitePricing({ packages }: SitePricingProps) {
  return (
    <>
      {/* Hero compact */}
      <section className="border-b border-border">
        <div className="mx-auto max-w-4xl px-4 pb-16 pt-16 text-center sm:px-6 lg:px-8 lg:pb-20 lg:pt-24">
          <p className="text-sm font-medium text-muted-foreground">Planos e preços</p>
          <h1 className="mt-5 text-balance text-4xl font-semibold tracking-tighter text-foreground sm:text-6xl">
            Qual plano combina <span className="text-primary">com sua equipe?</span>
          </h1>
          <p className="mt-6 text-lg text-muted-foreground">
            Conte como você vende e quantas pessoas vão usar o sistema. A equipe prepara uma proposta para a sua empresa.
          </p>
        </div>
      </section>

      <PricingTiers packages={packages} />

      {/* Confidence row */}
      <section className="border-y border-border py-12">
        <div className="mx-auto grid max-w-5xl grid-cols-1 gap-8 px-4 sm:grid-cols-3 sm:px-6 lg:px-8">
          {[
            { Icone: Headset, title: 'Atendimento em português', desc: 'Com quem faz o sistema.' },
            { Icone: FileText, title: 'Proposta detalhada', desc: 'Mensalidade e implantação em separado.' },
            { Icone: PackageCheck, title: 'Implantação acompanhada', desc: 'Cadastro dos materiais e treinamento.' },
          ].map((item) => (
            <div key={item.title}>
              <item.Icone aria-hidden className="size-6 text-primary" strokeWidth={1.75} />
              <div className="mt-4 text-base font-semibold text-foreground">{item.title}</div>
              <div className="mt-1 text-sm text-muted-foreground">{item.desc}</div>
            </div>
          ))}
        </div>
      </section>

      <PricingFaq />

      {/* Final CTA */}
      <section className="bg-primary py-20 text-primary-foreground sm:py-28">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <h2 className="max-w-3xl text-balance text-4xl font-semibold tracking-tight sm:text-5xl">
            Ainda em dúvida sobre qual plano?
          </h2>
          <p className="mt-5 max-w-2xl text-lg text-primary-foreground/80">
            Vamos comparar as opções com um pedido da sua empresa.
          </p>
          <div className="mt-10 flex flex-col gap-3 sm:flex-row">
            <Button size="lg" variant="secondary" asChild>
              <a href="/c/contact-us">Agendar demonstração</a>
            </Button>
            <Button
              size="lg"
              variant="outline"
              asChild
              className="border-primary-foreground/30 bg-transparent text-primary-foreground hover:bg-primary-foreground/10 hover:text-primary-foreground"
            >
              <a href="/#recursos">Ver recursos</a>
            </Button>
          </div>
        </div>
      </section>
    </>
  );
}

SitePricing.layout = (page: ReactNode) => <SiteLayout title="Preços">{page}</SiteLayout>;

export default SitePricing;
