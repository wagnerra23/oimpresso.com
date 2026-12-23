import { motion, useReducedMotion } from 'framer-motion';
import { Ruler, Shirt } from 'lucide-react';

interface Statistic {
  value?: string;
  label?: string;
  title?: string;
  number?: string;
}

interface SocialProofProps {
  statistics?: Statistic[] | null;
}

const SETORES = [
  { label: 'Comunicação visual', Icone: Ruler },
  { label: 'Loja de roupa', Icone: Shirt },
];

// Sem número no cadastro, o bloco some: o site não mostra número que ninguém mediu.
function normalizeStats(input: SocialProofProps['statistics']): { value: string; label: string }[] {
  if (!input || !Array.isArray(input) || input.length === 0) {
    return [];
  }

  return input
    .map((stat) => ({
      value: (stat.value ?? stat.number ?? '').toString(),
      label: (stat.label ?? stat.title ?? '').toString(),
    }))
    .filter((stat) => stat.value || stat.label);
}

export default function SocialProof({ statistics }: SocialProofProps) {
  const reduceMotion = useReducedMotion();
  const list = normalizeStats(statistics);

  return (
    <section className="border-y border-border py-8">
      <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div className="flex flex-wrap items-center gap-x-10 gap-y-4">
          <p className="text-sm text-muted-foreground">Feito para</p>
          {SETORES.map(({ label, Icone }) => (
            <span key={label} className="inline-flex items-center gap-2.5 text-base font-semibold text-foreground">
              <Icone aria-hidden className="size-5 text-primary" strokeWidth={1.75} />
              {label}
            </span>
          ))}
        </div>

        {list.length > 0 && (
          <div className="mt-8 grid grid-cols-1 gap-6 border-t border-border pt-8 sm:grid-cols-3">
            {list.map((stat, idx) => (
              <motion.div
                key={`${stat.label}-${idx}`}
                initial={{ opacity: 0, y: 12 }}
                whileInView={{ opacity: 1, y: 0 }}
                viewport={{ once: true, amount: 0.3 }}
                transition={{ duration: reduceMotion ? 0 : 0.4, delay: reduceMotion ? 0 : idx * 0.1 }}
              >
                <div className="text-3xl font-semibold tracking-tight tabular-nums text-foreground">{stat.value}</div>
                <div className="mt-1 text-sm text-muted-foreground">{stat.label}</div>
              </motion.div>
            ))}
          </div>
        )}
      </div>
    </section>
  );
}
