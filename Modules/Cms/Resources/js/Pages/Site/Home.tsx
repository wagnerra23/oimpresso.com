import type { ReactNode } from 'react';
import { Deferred } from '@inertiajs/react';
import SiteLayout from '@/Layouts/SiteLayout';
import Hero from '@/Components/Site/Hero';
import SocialProof from '@/Components/Site/SocialProof';
import FeatureGrid from '@/Components/Site/FeatureGrid';
import OrcamentoExemplo from '@/Components/Site/OrcamentoExemplo';
import CaminhoDoPedido from '@/Components/Site/CaminhoDoPedido';
import QuemFaz from '@/Components/Site/QuemFaz';
import JanaSection from '@/Components/Site/JanaSection';
import Faqs from '@/Components/Site/Faqs';
import Testimonials from '@/Components/Site/Testimonials';
import { Button } from '@/Components/ui/button';

interface SiteHomeProps {
  // D6.a (ADR 0155) — 4 props deferred no backend (CmsController@index).
  // Initial paint usa Hero + FeatureGrid com copy hardcoded; <Deferred> wrappa props
  // que dependem de CmsPage/CmsSiteDetail DB. Cada uma vem opcional (undefined no paint).
  page?: any;
  testimonials?: any[];
  faqs?: any[] | string | null;
  statistics?: any[] | null;
}

// Wave 10 D6.a: cada prop vem via Inertia::defer (per-key). Wrap em <Deferred>
// renderiza fallback shell até hidratar; componentes filhos JÁ tratam undefined/null
// (Hero/FeatureGrid recebem `page` opcional, SocialProof aceita null, etc.).
function SiteHome({ page, testimonials, faqs, statistics }: SiteHomeProps) {
  return (
    <>
      {/* Hero usa copy hardcoded fallback quando page=undefined → safe pra defer */}
      <Deferred data="page" fallback={<Hero page={null} />}>
        <Hero page={page} />
      </Deferred>

      <Deferred data="statistics" fallback={<SocialProof statistics={null} />}>
        <SocialProof statistics={Array.isArray(statistics) ? statistics : null} />
      </Deferred>

      <OrcamentoExemplo />

      <CaminhoDoPedido />

      <Deferred data="page" fallback={<FeatureGrid page={null} />}>
        <FeatureGrid page={page} />
      </Deferred>

      <JanaSection />

      <QuemFaz />

      <Deferred data="testimonials" fallback={<Testimonials testimonials={null} />}>
        <Testimonials testimonials={Array.isArray(testimonials) ? testimonials : null} />
      </Deferred>

      <Deferred data="faqs" fallback={<Faqs faqs={null} />}>
        <Faqs faqs={faqs ?? null} />
      </Deferred>

      {/* Final CTA */}
      <section className="relative isolate overflow-hidden border-t border-border bg-primary py-20 text-primary-foreground sm:py-24">
        <div
          aria-hidden
          className="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_center,_rgba(255,255,255,0.18)_0%,_transparent_60%)]"
        />
        <div className="mx-auto max-w-3xl px-4 text-center sm:px-6 lg:px-8">
          <h2 className="text-3xl font-bold tracking-tight sm:text-4xl">
            Traga três orçamentos seus. A gente refaz na sua frente.
          </h2>
          <p className="mt-4 text-base text-primary-foreground/80">
            Em 30 minutos você compara o valor com o seu.
          </p>
          <div className="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
            <Button size="lg" variant="secondary" asChild>
              <a href="/c/contact-us">Agendar demonstração</a>
            </Button>
            <Button
              size="lg"
              variant="outline"
              asChild
              className="border-primary-foreground/30 bg-transparent text-primary-foreground hover:bg-primary-foreground/10 hover:text-primary-foreground"
            >
              <a href="/c/contact-us">Tirar uma dúvida</a>
            </Button>
          </div>
        </div>
      </section>
    </>
  );
}

SiteHome.layout = (page: ReactNode) => <SiteLayout title="Sistema para comunicação visual">{page}</SiteLayout>;

export default SiteHome;
