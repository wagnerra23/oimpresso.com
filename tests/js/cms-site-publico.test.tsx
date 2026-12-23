import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import FeatureGrid from '@/Components/Site/FeatureGrid';
import Testimonials from '@/Components/Site/Testimonials';
import Faqs from '@/Components/Site/Faqs';
import PricingTiers from '@/Components/Site/PricingTiers';
import OrcamentoExemplo from '@/Components/Site/OrcamentoExemplo';

vi.mock('framer-motion', () => ({
  useReducedMotion: () => true,
  motion: Object.fromEntries(['div', 'figure'].map((tag) => [tag, ({ children }: React.PropsWithChildren) => <div>{children}</div>])),
}));

afterEach(cleanup);

describe('Site público', () => {
  it('preserva conteúdo editado sem exibir a identificação do depoimento nem reservar foto', () => {
    const feature = { title: 'Título editado', content: [{ title: 'Destaque do painel' }] };
    const { container } = render(<>
      <FeatureGrid page={{ page_meta: [{ meta_key: 'feature', meta_value: JSON.stringify(feature) }] }} />
      <Faqs faqs={JSON.stringify([{ question: 'Pergunta do painel', answer: 'Resposta do painel' }])} />
      <Testimonials testimonials={[{ title: 'Identificação privada', content: '<p>Texto do painel</p>' }]} />
    </>);
    for (const text of ['Título editado', 'Destaque do painel', 'Resposta do painel', 'Texto do painel']) {
      expect(screen.getByText(text)).toBeTruthy();
    }
    expect(container.querySelector('img')).toBeNull();
    expect(container.textContent).not.toContain('Identificação privada');
  });

  it('preço zerado e parâmetros de teste não geram oferta', () => {
    const { container } = render(<PricingTiers packages={[{
      id: 1, name: 'Equipe', trial_days: 14, price: '0.00', description: 'Oferta antiga',
      invoice_count: 5, custom_permissions: { whatsapp_module: true },
    }]} />);
    expect(screen.getByText('Sob consulta')).toBeTruthy();
    expect(container.textContent).not.toMatch(/grátis|14 dias|oferta antiga|whatsapp|nf-e/i);
    expect(screen.getByRole('link').getAttribute('href')).toBe('/c/contact-us');
  });

  it('mantém o preço e o intervalo do pacote pago', () => {
    render(<PricingTiers packages={[{ id: 2, name: 'Equipe', price: '250.50', interval: 'months', interval_count: 3 }]} />);
    expect(screen.getByText(/250,50/)).toBeTruthy();
    expect(screen.getByText('/3 meses')).toBeTruthy();
  });

  it('troca a etapa e preserva o texto caso a captura falhe', () => {
    render(<OrcamentoExemplo />);
    fireEvent.click(screen.getByRole('button', { name: 'Aprovação' }));
    fireEvent.error(screen.getByRole('img'));
    expect(screen.queryByRole('img')).toBeNull();
    expect(screen.getByText(/abre o link/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Produção' }));
    expect(screen.getByRole('img').getAttribute('src')).toBe('/img/site/peca.webp');
  });
});
