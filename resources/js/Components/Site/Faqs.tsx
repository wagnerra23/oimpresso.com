import { motion, useReducedMotion } from 'framer-motion';
import { Grid } from '@/Components/layout';

interface Faq {
  question?: string;
  answer?: string;
}

interface FaqsProps {
  faqs?: Faq[] | string | null;
}

const FALLBACK_FAQS: Faq[] = [
  {
    question: 'O oimpresso atende quais ramos?',
    answer:
      'Comunicação visual e loja de roupa. Na demonstração você vê as telas do seu ramo.',
  },
  {
    question: 'Preciso instalar algo no computador?',
    answer:
      'Não. Você abre no navegador do computador ou do celular.',
  },
  {
    question: 'Já posso emitir nota fiscal?',
    answer:
      'Ainda não prometemos nota fiscal para cliente novo. Até a primeira nota de teste sair com o seu certificado, você continua emitindo onde emite hoje.',
  },
  {
    question: 'Quem coloca o sistema para funcionar?',
    answer:
      'Nós. A implantação inclui o cadastro dos seus materiais e o treinamento da equipe.',
  },
];

function normalizeFaqs(input: FaqsProps['faqs']): Faq[] {
  if (!input) return FALLBACK_FAQS;

  let parsed: unknown = input;
  if (typeof input === 'string') {
    try {
      parsed = JSON.parse(input);
    } catch {
      return FALLBACK_FAQS;
    }
  }

  if (!Array.isArray(parsed) || parsed.length === 0) return FALLBACK_FAQS;

  const valid = parsed
    .filter((item): item is Faq => typeof item === 'object' && item !== null)
    .filter((item) => (item.question ?? '').toString().trim() !== '');

  return valid.length > 0 ? valid : FALLBACK_FAQS;
}

export default function Faqs({ faqs }: FaqsProps) {
  const reduceMotion = useReducedMotion();
  const list = normalizeFaqs(faqs);

  return (
    <section id="faqs" className="scroll-mt-16 border-t border-border py-20 sm:py-28">
      <Grid gap={10} className="mx-auto max-w-7xl px-4 sm:px-6 lg:grid-cols-3 lg:gap-16 lg:px-8">
        <div>
          <p className="text-sm font-medium text-primary">Perguntas frequentes</p>
          <h2 className="mt-4 text-balance text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
            Tudo o que você precisa saber antes de começar
          </h2>
        </div>

        <div className="divide-y divide-border border-y border-border lg:col-span-2">
          {list.map((faq, idx) => (
            <motion.div
              key={`${faq.question}-${idx}`}
              initial={{ opacity: 0, y: 12 }}
              whileInView={{ opacity: 1, y: 0 }}
              viewport={{ once: true, amount: 0.2 }}
              transition={{
                duration: reduceMotion ? 0 : 0.4,
                delay: reduceMotion ? 0 : idx * 0.05,
              }}
              className="grid gap-2 py-7 sm:grid-cols-2 sm:gap-8"
            >
              <h3 className="text-base font-semibold text-foreground">{faq.question}</h3>
              {faq.answer && (
                <p className="text-base leading-relaxed text-muted-foreground">{faq.answer}</p>
              )}
            </motion.div>
          ))}
        </div>
      </Grid>
    </section>
  );
}
