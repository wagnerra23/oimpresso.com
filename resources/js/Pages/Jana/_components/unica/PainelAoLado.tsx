// O que abre ao lado da conversa: Tarefas, Metas e Ajustes. Nenhuma peça é nova: são as de
// /forja/motor e do Painel da Jana, com as mesmas rotas; em Ajustes entram também os módulos conectados. Aprovar confere o texto que o dono viu.

import { Link } from '@inertiajs/react';
import { ChartLine } from 'lucide-react';
import { useState } from 'react';
import { Stack, Inline, Grid } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import AvisoNoCelular from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/AvisoNoCelular';
import DegrausDeConfianca from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DegrausDeConfianca';
import EmailEAgenda from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/EmailEAgenda';
import EnvioAoCliente from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/EnvioAoCliente';
import EnvioAPessoas from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/EnvioAPessoas';
import JeitoDeEscrever from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/JeitoDeEscrever';
import MemoriaDoDono from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/MemoriaDoDono';
import { AvisoDePausa, BotaoPausar } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/PausaDoMotor';
import RegrasDoDono from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/RegrasDoDono';
import type { RegistroLigado } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/tipos';
import { MetaCard } from '../../Index';
import JanaMetaDrawer from '../JanaMetaDrawer';
import JanaMetaNovaDrawer from '../JanaMetaNovaDrawer';
import type { Meta } from '../metaFormat';
import AjustesDosModulos, { type ModuloNaJana } from './AjustesDosModulos';
import type { Lado } from './lado';
import { Carregando, MolduraDoLado } from './MolduraDoLado';
import { chegou, type PartesDoDono } from './partesDoDono';
import TarefasDaJana from './TarefasDaJana';

/** `id` é quantos dias à frente (CaixaAoLado, no Financeiro). */
const CAIXA_DA_SEMANA: RegistroLigado = { tipo: 'caixa', id: 7, rotulo: 'Caixa da semana', valor: null, destaque: null };

const TITULO: Record<Lado, string> = { tarefas: 'Tarefas', metas: 'Metas', ajustes: 'Ajustes' };

function Metas({ metas, podeGerenciar, onAbrirCaixa }: { metas?: Meta[]; podeGerenciar: boolean; onAbrirCaixa?: () => void }) {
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
        {onAbrirCaixa && (
          <Button size="sm" variant="outline" onClick={onAbrirCaixa}>
            Caixa da semana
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
  podeVerCaixa,
  modulos,
  onAbrir,
  onAbrirFicha,
  onFechar,
  focoVez,
}: {
  lado: Lado;
  ehDono: boolean;
  dono: Partial<PartesDoDono>;
  metas?: Meta[];
  podeGerenciarMetas: boolean;
  podeVerCaixa?: boolean;
  /** Módulos que esta pessoa pode configurar; `undefined` = ainda chegando. */
  modulos?: ModuloNaJana[];
  onAbrir: (lado: Lado) => void;
  onAbrirFicha: (r: RegistroLigado) => void;
  onFechar: () => void;
  focoVez?: number;
}) {
  return (
    <MolduraDoLado
      focoVez={focoVez}
      titulo={TITULO[lado]}
      voltarPara="Ajustes"
      onVoltar={lado === 'metas' ? () => onAbrir('ajustes') : undefined}
      onFechar={onFechar}
    >
      {lado === 'tarefas' && ehDono && (chegou(dono) ? <TarefasDaJana dono={dono} onAbrirFicha={onAbrirFicha} /> : <Carregando />)}
      {lado === 'metas' && (
        <Metas
          metas={metas}
          podeGerenciar={podeGerenciarMetas}
          onAbrirCaixa={podeVerCaixa ? () => onAbrirFicha(CAIXA_DA_SEMANA) : undefined}
        />
      )}
      {lado === 'ajustes' && (
        <>
          <Button size="sm" variant="outline" className="mb-2" onClick={() => onAbrir('metas')}>
            <ChartLine className="h-4 w-4" aria-hidden /> Metas
          </Button>
          <AjustesDaJana ehDono={ehDono} dono={dono} />
          {modulos ? <AjustesDosModulos modulos={modulos} /> : <Skeleton className="mt-8 h-24 w-full" />}
        </>
      )}
    </MolduraDoLado>
  );
}
