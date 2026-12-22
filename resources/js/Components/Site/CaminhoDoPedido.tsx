import { Grid, Stack } from '@/Components/layout';
import TelaDoSistema from '@/Components/Site/TelaDoSistema';

const PASSOS = [
  {
    titulo: 'A produção recebe a ordem de serviço pronta',
    texto: 'Material, medida, acabamento e arte já vão juntos. Ninguém digita o pedido de novo.',
    tela: { src: '/img/site/ordem-de-servico.webp', width: 1500, height: 983, alt: 'Ordem de serviço com a lona, os acabamentos e o prazo' },
  },
  {
    titulo: 'A instalação tem dia, equipe e veículo',
    texto: 'A semana inteira aparece numa tela. O sistema não deixa marcar a mesma pessoa em dois lugares ao mesmo tempo.',
    tela: { src: '/img/site/agenda.webp', width: 1500, height: 725, alt: 'Agenda de instalação da semana, por pessoa da equipe' },
  },
];

export default function CaminhoDoPedido() {
  return (
    <section id="recursos" className="border-t border-border bg-muted/40 pt-20 sm:pt-24">
      <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <h2 className="max-w-2xl text-3xl font-bold tracking-tight text-foreground sm:text-4xl">
          Entre a aprovação e a instalação, cada um sabe o que fazer.
        </h2>
        <Stack gap={12} className="mt-12">
          {PASSOS.map((p, i) => (
            <Grid key={p.titulo} gap={8} className="items-center lg:grid-cols-5">
              <div className={i % 2 ? 'lg:order-2 lg:col-span-2' : 'lg:col-span-2'}>
                <h3 className="text-2xl font-bold tracking-tight text-foreground">{p.titulo}</h3>
                <p className="mt-3 text-base leading-relaxed text-muted-foreground">{p.texto}</p>
              </div>
              <div className="lg:col-span-3">
                <TelaDoSistema {...p.tela} />
              </div>
            </Grid>
          ))}
        </Stack>
        <p className="mt-8 text-sm text-muted-foreground">Telas do sistema com dados de exemplo.</p>
      </div>
    </section>
  );
}
