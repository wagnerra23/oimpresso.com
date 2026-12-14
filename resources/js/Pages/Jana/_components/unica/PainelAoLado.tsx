// O que abre ao lado da conversa: Tarefas, Metas e Ajustes. Nenhuma peça é nova: são as de
// /forja/motor e do Painel da Jana, com as mesmas rotas; em Ajustes entram também os módulos conectados. Aprovar confere o texto que o dono viu.

import { Link } from '@inertiajs/react';
import { ChartLine, ChevronLeft, X } from 'lucide-react';
import { useState } from 'react';
import { Stack, Inline, Grid } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import AvisoNoCelular from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/AvisoNoCelular';
import DecisoesDoDia from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DecisoesDoDia';
import DegrausDeConfianca from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DegrausDeConfianca';
import EmailEAgenda from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/EmailEAgenda';
import EnvioAoCliente from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/EnvioAoCliente';
import EnvioAPessoas from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/EnvioAPessoas';
import JanelaDeDesfazer from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/JanelaDeDesfazer';
import JeitoDeEscrever from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/JeitoDeEscrever';
import MemoriaDoDono from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/MemoriaDoDono';
import { AvisoDePausa, BotaoPausar } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/PausaDoMotor';
import RegrasDoDono from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/RegrasDoDono';
import RelatorioMensal from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/RelatorioMensal';
import ResultadoDaSemana from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/ResultadoDaSemana';
import RotinasDoDono from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/RotinasDoDono';
import ValoresParaConfirmar from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/ValoresParaConfirmar';
import { MetaCard } from '../../Index';
import JanaMetaDrawer from '../JanaMetaDrawer';
import JanaMetaNovaDrawer from '../JanaMetaNovaDrawer';
import type { Meta } from '../metaFormat';
import AjustesDosModulos, { type ModuloNaJana } from './AjustesDosModulos';
import type { Lado } from './lado';
import { chegou, type PartesDoDono } from './partesDoDono';

const TITULO: Record<Lado, string> = { tarefas: 'Tarefas', metas: 'Metas', ajustes: 'Ajustes' };

function Carregando() {
  return (
    <Stack gap={3} aria-busy="true" aria-label="Carregando">
      <Skeleton className="h-24 w-full" />
      <Skeleton className="h-24 w-full" />
    </Stack>
  );
}

function Tarefas({ dono }: { dono: Partial<PartesDoDono> }) {
  const [alvo, setAlvo] = useState<number | null>(null);
  if (!chegou(dono)) return <Carregando />;
  return (
    <>
      {dono.emPausa && <AvisoDePausa />}
      <ValoresParaConfirmar pendentes={dono.valoresParaConfirmar ?? []} />
      <JanelaDeDesfazer janelas={dono.desfazer ?? []} />
      <DecisoesDoDia
        objetivos={dono.objetivos}
        propostas={dono.propostas}
        decididas={dono.decididas}
        envioLigado={dono.envioLigado}
        motivosRecusa={dono.motivosRecusa}
        trabalhos={dono.trabalhos}
        alvo={alvo}
        onAlvo={setAlvo}
      />
      <RotinasDoDono rotinas={dono.rotinas ?? []} />
      <ResultadoDaSemana semana={dono.semana} />
      <RelatorioMensal relatorio={dono.relatorio} />
    </>
  );
}

function Metas({ metas, podeGerenciar }: { metas?: Meta[]; podeGerenciar: boolean }) {
  const [aberta, setAberta] = useState<{ meta: Meta; periodo: string | null } | null>(null);
  const [nova, setNova] = useState(false);
  if (!metas) return <Carregando />;
  return (
    <Stack gap={3}>
      {metas.length === 0 ? (
        <p className="text-sm text-muted-foreground">Nenhuma meta ativa.</p>
      ) : (
        <Grid fit="sm" gap={2}>
          {metas.map((m) => (
            <MetaCard key={m.id} meta={m} onOpen={(meta, periodo) => setAberta({ meta, periodo })} />
          ))}
        </Grid>
      )}
      <Inline gap={2} wrap>
        {podeGerenciar && (
          <Button size="sm" onClick={() => setNova(true)}>
            Nova meta
          </Button>
        )}
        <Button size="sm" variant="outline" asChild>
          <Link href="/ia/alertas">Ver alertas</Link>
        </Button>
        <Button size="sm" variant="outline" asChild>
          <Link href="/ia?classico=1">Números do negócio</Link>
        </Button>
      </Inline>
      <JanaMetaNovaDrawer aberto={nova} onClose={() => setNova(false)} />
      <JanaMetaDrawer meta={aberta?.meta ?? null} periodo={aberta?.periodo ?? null} onClose={() => setAberta(null)} />
    </Stack>
  );
}

function AjustesDaJana({ ehDono, dono }: { ehDono: boolean; dono: Partial<PartesDoDono> }) {
  const memoria = (
    <Button size="sm" variant="outline" asChild>
      <Link href="/ia/memoria">O que a Jana lembra</Link>
    </Button>
  );
  if (!ehDono) return memoria;
  if (!chegou(dono)) return <Carregando />;
  return (
    <>
      <Inline gap={2} wrap>
        {!dono.emPausa && <BotaoPausar />}
        {memoria}
      </Inline>
      {dono.emPausa && <AvisoDePausa />}
      <DegrausDeConfianca degraus={dono.degraus ?? []} propostas={dono.propostas} />
      <RegrasDoDono regras={dono.regrasCliente ?? []} />
      <MemoriaDoDono />
      <JeitoDeEscrever />
      <EnvioAoCliente envio={dono.envio} regras={dono.regrasEnvio ?? []} />
      {dono.envioPessoas && <EnvioAPessoas envio={dono.envioPessoas} horario={dono.envio.horario} />}
      {dono.avisoCelular && <AvisoNoCelular aviso={dono.avisoCelular} />}
      <EmailEAgenda />
    </>
  );
}

export default function PainelAoLado({
  lado,
  ehDono,
  dono,
  metas,
  podeGerenciarMetas,
  modulos,
  onAbrir,
  onFechar,
}: {
  lado: Lado;
  ehDono: boolean;
  dono: Partial<PartesDoDono>;
  metas?: Meta[];
  podeGerenciarMetas: boolean;
  /** Módulos que esta pessoa pode configurar; `undefined` = ainda chegando. */
  modulos?: ModuloNaJana[];
  onAbrir: (lado: Lado) => void;
  onFechar: () => void;
}) {
  return (
    <Stack asChild gap={0} className="h-full min-h-0 bg-background">
      <aside id="jana-lado" aria-label={TITULO[lado]} data-contract="unica-lado">
        <Inline justify="between" className="shrink-0 border-b border-border px-4 py-2">
          <Inline gap={1}>
            {lado === 'metas' && (
              <Button variant="ghost" size="sm" onClick={() => onAbrir('ajustes')} aria-label="Voltar para Ajustes">
                <ChevronLeft className="h-4 w-4" aria-hidden />
              </Button>
            )}
            <h2 className="text-sm font-semibold">{TITULO[lado]}</h2>
          </Inline>
          <Button variant="ghost" size="sm" onClick={onFechar} aria-label={`Fechar ${TITULO[lado]}`}>
            <X className="h-4 w-4" aria-hidden />
          </Button>
        </Inline>
        <div className="min-h-0 flex-1 overflow-y-auto px-4 py-3">
          {lado === 'tarefas' && ehDono && <Tarefas dono={dono} />}
          {lado === 'metas' && <Metas metas={metas} podeGerenciar={podeGerenciarMetas} />}
          {lado === 'ajustes' && (
            <>
              <Button size="sm" variant="outline" className="mb-2" onClick={() => onAbrir('metas')}>
                <ChartLine className="h-4 w-4" aria-hidden /> Metas
              </Button>
              <AjustesDaJana ehDono={ehDono} dono={dono} />
              {modulos ? <AjustesDosModulos modulos={modulos} /> : <Skeleton className="mt-8 h-24 w-full" />}
            </>
          )}
        </div>
      </aside>
    </Stack>
  );
}
