// O que abre ao lado da conversa: Tarefas, Artefatos, Metas e Ajustes. Fora Artefatos (UC-JUNICA-54), nenhuma peça é nova: são as de
// /forja/motor e do Painel da Jana, com as mesmas rotas; em Ajustes entram também os módulos conectados. Aprovar confere o texto que o dono viu.

import { Link } from '@inertiajs/react';
import { ChartLine } from 'lucide-react';
import { useState } from 'react';
import { Stack, Inline, Grid } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { AvisoNoCelular, EmailEAgenda, EnvioAoCliente, EnvioAPessoas, JeitoDeEscrever, MemoriaDoDono, AvisoDePausa, BotaoPausar, RegrasDoDono } from './motor';
import type { RegistroLigado } from './motor';
import { MetaCard } from '../MetaCard';
import JanaMetaDrawer from '../JanaMetaDrawer';
import JanaMetaNovaDrawer from '../JanaMetaNovaDrawer';
import type { Meta } from '../metaFormat';
import ArtefatosDaJana from './ArtefatosDaJana';
import { comoAba } from './abas';
import AjustesDosModulos, { type ModuloNaJana } from './AjustesDosModulos';
import QuemResponde from './QuemResponde';
import FazSozinha from './FazSozinha';
import type { Lado } from './lado';
import { Carregando, MolduraDoLado } from './MolduraDoLado';
import PlanoDaJana, { type UsoDaIa } from './PlanoDaJana';
import RegistroDaJana from './RegistroDaJana';
import { chegou, type PartesDoDono } from './partesDoDono';
import TarefasDaJana from './TarefasDaJana';

/** `id` é quantos dias à frente (CaixaAoLado, no Financeiro). */
const CAIXA_DA_SEMANA: RegistroLigado = { tipo: 'caixa', id: 7, rotulo: 'Caixa da semana', valor: null, destaque: null };

const TITULO: Record<Lado, string> = { tarefas: 'Tarefas', artefatos: 'Artefatos', metas: 'Metas', ajustes: 'Ajustes' };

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

function AjustesDaJana({ ehDono, dono, podeConectarClaude }: { ehDono: boolean; dono: Partial<PartesDoDono>; podeConectarClaude?: boolean }) {
  const portas = (
    <>
      <Button size="sm" variant="outline" asChild>
        <Link href="/ia/memoria">O que a Jana lembra</Link>
      </Button>
      {podeConectarClaude && (
        <Button size="sm" variant="outline" asChild>
          <Link href="/ia/conectar-claude">Conectar meu Claude</Link>
        </Button>
      )}
    </>
  );
  if (!ehDono) return <Inline gap={2} wrap>{portas}</Inline>;
  if (!chegou(dono)) return <Carregando />;
  return (
    <>
      <Inline gap={2} wrap>
        {!dono.emPausa && <BotaoPausar />}
        {portas}
      </Inline>
      {dono.emPausa && <AvisoDePausa />}
      <FazSozinha degraus={dono.degraus ?? []} propostas={dono.propostas} />
      {dono.responsaveis && <QuemResponde dados={dono.responsaveis} />}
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
  podeConectarClaude,
  modulos,
  usoDaIa,
  onAbrir,
  onAbrirFicha,
  onFechar,
  onPedirTarefa,
  focarPedido,
  focoVez,
  porCima = false,
  pegadas,
  onPegar,
}: {
  lado: Lado;
  ehDono: boolean;
  dono: Partial<PartesDoDono>;
  metas?: Meta[];
  podeGerenciarMetas: boolean;
  podeVerCaixa?: boolean;
  /** Só quem abre a tela de conexões vê o botão (UC-JUNICA-88). */
  podeConectarClaude?: boolean;
  /** Módulos que esta pessoa pode configurar; `undefined` = ainda chegando. */
  modulos?: ModuloNaJana[];
  /** Ajustes › Plano: uso do mês (UC-JUNICA-49); `undefined` = ainda chegando. */
  usoDaIa?: UsoDaIa;
  onAbrir: (lado: Lado) => void;
  onAbrirFicha: (r: RegistroLigado) => void;
  onFechar: () => void;
  /** Sem ela (a IA fora do ar), Tarefas não mostra o campo de pedir. */
  onPedirTarefa?: (texto: string) => void;
  /** Cada valor novo leva o foco ao campo de pedir tarefa (o "+" do campo, UC-JUNICA-52). */
  focarPedido?: number;
  focoVez?: number;
  /** Celular: cobre a conversa (UC-JUNICA-40). */
  porCima?: boolean;
  /** Tarefas › Com a equipe (UC-JUNICA-86): o que o dono pegou para decidir. */
  pegadas?: ReadonlySet<number>;
  onPegar?: (id: number) => void;
}) {
  return (
    <MolduraDoLado
      focoVez={focoVez}
      titulo={TITULO[lado]}
      voltarPara="Ajustes"
      onVoltar={lado === 'metas' ? () => onAbrir('ajustes') : undefined}
      onFechar={onFechar}
      porCima={porCima}
    >
      {lado === 'tarefas' && ehDono && (chegou(dono) ? <TarefasDaJana dono={dono} onAbrirFicha={onAbrirFicha} onPedir={onPedirTarefa} focarPedido={focarPedido} pegadas={pegadas} onPegar={onPegar} /> : <Carregando />)}
      {lado === 'artefatos' && ehDono && (dono.artefatos ? <ArtefatosDaJana artefatos={dono.artefatos} onAbrir={(a) => onAbrirFicha(comoAba(a))} /> : <Carregando />)}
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
          <AjustesDaJana ehDono={ehDono} dono={dono} podeConectarClaude={podeConectarClaude} />
          <PlanoDaJana uso={usoDaIa} />
          {/* Só com a chave ligada o servidor manda o registro (UC-JUNICA-58). */}
          {ehDono && dono.registro && <RegistroDaJana itens={dono.registro} />}
          {modulos ? <AjustesDosModulos modulos={modulos} /> : <Skeleton className="mt-8 h-24 w-full" />}
        </>
      )}
    </MolduraDoLado>
  );
}
