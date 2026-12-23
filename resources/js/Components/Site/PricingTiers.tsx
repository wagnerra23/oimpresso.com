import { Button } from '@/Components/ui/button';
import { motion, useReducedMotion } from 'framer-motion';

interface Tier {
  name: string;
  tagline: string;
  price: string;
  priceSuffix: string;
  cta: { label: string; href: string };
  highlighted?: boolean;
  features: string[];
  ctaVariant?: 'default' | 'outline' | 'secondary';
}

interface PackageRow {
  id: number | string;
  name: string;
  description?: string | null;
  price?: number | string | null;
  interval?: string | null;
  interval_count?: number | null;
  trial_days?: number | null;
  location_count?: number | null;
  user_count?: number | null;
  product_count?: number | null;
  invoice_count?: number | null;
  custom_permissions?: Record<string, any> | null;
  sort_order?: number | null;
}

interface PricingTiersProps {
  packages?: PackageRow[] | null;
}

// Usado enquanto não há plano público no cadastro de pacotes. O valor nunca fica no código:
// ele vem do pacote, em Superadmin › Pacotes.
const FALLBACK_TIERS: Tier[] = [
  {
    name: 'Essencial',
    tagline: 'Para organizar do orçamento ao recebimento.',
    price: 'Sob consulta',
    priceSuffix: '',
    cta: { label: 'Agendar demonstração', href: '/c/contact-us' },
    ctaVariant: 'outline',
    features: [
      'Orçamento por m² e aprovação pelo link',
      'Ordem de serviço por etapas',
      'Vendas e contas a receber',
      'Até 3 usuários, 1 CNPJ',
    ],
  },
  {
    name: 'Profissional',
    tagline: 'Para a equipe inteira, com a Jana junto.',
    price: 'Sob consulta',
    priceSuffix: '',
    cta: { label: 'Agendar demonstração', href: '/c/contact-us' },
    highlighted: true,
    features: [
      'Tudo do Essencial',
      'Jana, sua funcionária virtual',
      'Resumo da manhã com as decisões do dia',
      'Usuários sem limite, 1 CNPJ',
    ],
  },
];

function formatPrice(value: number | string | null | undefined): string {
  if (value === null || value === undefined || value === '') return 'Sob consulta';
  const num = typeof value === 'string' ? Number(value) : value;
  if (!Number.isFinite(num) || num <= 0) return 'Sob consulta';
  return new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(num);
}

function tiersFromPackages(packages: PackageRow[]): Tier[] {
  // O catálogo interno traz permissões técnicas e condições que não são ofertas públicas.
  return packages.map((pkg) => {
    const price = formatPrice(pkg.price);
    const unit = { months: 'mês', years: 'ano', days: 'dia' }[pkg.interval ?? 'months'];
    const count = pkg.interval_count ?? 1;
    const period = count === 1 ? unit : unit && count > 1
      ? `${count} ${unit === 'mês' ? 'meses' : unit + 's'}` : undefined;
    const features: string[] = [];
    if (pkg.user_count && pkg.user_count > 0) {
      features.push(pkg.user_count === 1 ? '1 usuário' : `Até ${pkg.user_count} usuários`);
    }
    if (pkg.product_count && pkg.product_count > 0) {
      features.push(pkg.product_count === 1 ? '1 produto' : `Até ${pkg.product_count} produtos`);
    }
    return {
      name: /gr[aá]tis|gratuit|trial|sem fidelidade|14\s*dias/i.test(pkg.name) ? 'Plano sob consulta' : pkg.name,
      tagline: '',
      price: period ? price : 'Sob consulta',
      priceSuffix: price === 'Sob consulta' || !period ? '' : `/${period}`,
      cta: { label: 'Solicitar proposta', href: '/c/contact-us' },
      features: features.length ? features : ['Consulte as condições com a equipe'],
    };
  });
}

export default function PricingTiers({ packages }: PricingTiersProps) {
  const reduceMotion = useReducedMotion();
  const tiers =
    packages && Array.isArray(packages) && packages.length > 0
      ? tiersFromPackages(packages)
      : FALLBACK_TIERS;

  return (
    <section className="py-16 sm:py-20">
      <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div className={`grid gap-6 ${tiers.length === 1 ? 'mx-auto max-w-lg' : tiers.length === 2 ? 'mx-auto max-w-4xl lg:grid-cols-2' : 'lg:grid-cols-3'}`}>
          {tiers.map((tier, idx) => {
            const isHighlighted = tier.highlighted;
            return (
              <motion.div
                key={`${tier.name}-${idx}`}
                initial={{ opacity: 0, y: 20 }}
                whileInView={{ opacity: 1, y: 0 }}
                viewport={{ once: true, amount: 0.2 }}
                transition={{
                  duration: reduceMotion ? 0 : 0.45,
                  delay: reduceMotion ? 0 : idx * 0.08,
                }}
                className={`relative flex flex-col min-w-0 break-words rounded-xl border p-5 sm:p-8 ${
                  isHighlighted
                    ? 'border-primary bg-primary/5 text-foreground shadow-2xl shadow-primary/20'
                    : 'border-border bg-card'
                }`}
              >
                {isHighlighted && (
                  <span className="mb-4 w-fit rounded-full bg-primary px-3 py-1 text-xs font-semibold text-primary-foreground">
                    Equipe completa
                  </span>
                )}

                <div>
                  <h3 className="text-xl font-semibold text-foreground">{tier.name}</h3>
                  {tier.tagline && (
                    <p className="mt-3 text-base text-muted-foreground">{tier.tagline}</p>
                  )}
                </div>

                <div className="mt-6 flex flex-wrap items-baseline gap-2">
                  <span className="text-3xl sm:text-4xl font-semibold tracking-tight tabular-nums text-foreground">
                    {tier.price}
                  </span>
                  {tier.priceSuffix && (
                    <span className="text-sm text-muted-foreground">{tier.priceSuffix}</span>
                  )}
                </div>

                <ul className="mt-8 flex-1 space-y-4 border-t border-border pt-8 text-base">
                  {tier.features.map((feature) => (
                    <li key={feature} className="flex items-start gap-3">
                      <svg
                        className="mt-1 h-4 w-4 shrink-0 text-primary"
                        viewBox="0 0 20 20"
                        fill="currentColor"
                        aria-hidden
                      >
                        <path
                          fillRule="evenodd"
                          d="M16.704 5.29a1 1 0 010 1.42l-7.79 7.793a1 1 0 01-1.414 0L3.296 10.3a1 1 0 011.414-1.414l3.498 3.497 7.083-7.092a1 1 0 011.413 0z"
                          clipRule="evenodd"
                        />
                      </svg>
                      <span className="text-foreground">{feature}</span>
                    </li>
                  ))}
                </ul>

                <div className="mt-10">
                  <Button
                    asChild
                    variant={tier.ctaVariant ?? (isHighlighted ? 'default' : 'outline')}
                    size="lg"
                    className="w-full"
                  >
                    <a href={tier.cta.href}>{tier.cta.label}</a>
                  </Button>
                </div>
              </motion.div>
            );
          })}
        </div>

        <p className="mt-10 text-center text-sm text-muted-foreground">
          Contrato de 12 meses, com implantação feita pela nossa equipe. A proposta traz a mensalidade e a implantação.
        </p>
      </div>
    </section>
  );
}
