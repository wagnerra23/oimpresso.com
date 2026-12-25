// Motor de documentos e prontidão (US-ASSOC-007 · 009 · ADR 0463 D3/D5). Blocos da tela Documentos e
// diretoria: aviso de vencimento (30 dias), fila de conferência do que as associadas enviaram pelo link + PIN,
// prontidão das 5 certidões por esfera, cadastros oficiais como processo e o catálogo de tipos.
// Avisa e não trava: nada aqui bloqueia outra ação. Laudo, exame e receita nunca entram (núcleo do paciente).
import { Link } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, ClipboardCheck, ListChecks, ShieldCheck } from 'lucide-react';
import { Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { dataBR } from './tipos';
import { ErroDaAcao } from './ErroDaAcao';
import { useAcao } from './useAcao';

export type SituacaoDoc = 'enviado' | 'em_conferencia' | 'aceito' | 'recusado';

const SITUACAO_DOC: Record<SituacaoDoc, { rotulo: string; variante: 'neutral' | 'info' | 'success' | 'danger' }> = {
  enviado: { rotulo: 'Enviado', variante: 'neutral' },
  em_conferencia: { rotulo: 'Em conferência', variante: 'info' },
  aceito: { rotulo: 'Aceito', variante: 'success' },
  recusado: { rotulo: 'Recusado', variante: 'danger' },
};

export interface TipoCatalogo { chave: string; nome: string; quem_envia: string; validade_dias: number | null; formatos: string[]; sensivel: boolean; esfera: string | null }
export interface AvisoVencimento { id: number; tipo: string; nome: string; validade: string; dias: number }
export interface AConferir { id: number; tipo: string; nome_tipo: string; situacao: SituacaoDoc; enviado_em: string; versao_nova: boolean; associada_id: number; associada: string; url: string }
export interface Prontidao {
  verde: boolean; em_dia: number; total: number; anos_cnpj: number;
  esferas: { chave: string; rotulo: string; certidoes: { tipo: string; nome: string; em_dia: boolean; validade: string | null }[]; certidoes_em_dia: boolean; anos_exigidos: number; tempo_ok: boolean; pronta: boolean }[];
}
export interface CadastroOficial { modelo_id: number; nome: string; processo: { id: number; situacao: string; etapa: string; atraso: number | null; faltam: string[] } | null }

export function BadgeSituacao({ situacao }: { situacao: string }) {
  const s = SITUACAO_DOC[situacao as SituacaoDoc] ?? SITUACAO_DOC.enviado;
  return <Badge variant={s.variante}>{s.rotulo}</Badge>;
}

/** Ações de conferência: em conferência → aceitar ou recusar (com motivo, que quem enviou vê). */
export function ConferirDocumento({ id, situacao }: { id: number; situacao: string }) {
  if (situacao === 'aceito' || situacao === 'recusado') return null;
  return <AcoesDeConferencia id={id} situacao={situacao} />;
}

function AcoesDeConferencia({ id, situacao }: { id: number; situacao: string }) {
  const { erro, fecharErro, ocupado, enviar } = useAcao();
  const { pedir, dialogo } = useConfirmarAcao();
  const url = `/associacoes/documentos/${id}/conferir`;
  const recusar = () => pedir({
    titulo: 'Recusar este documento?',
    descricao: 'Quem enviou vai ver o motivo e pode mandar outro.',
    rotuloConfirmar: 'Recusar documento',
    perigo: true,
    justificativa: { rotulo: 'Motivo da recusa', minimo: 3, maximo: 255 },
    onConfirmar: (motivo) => enviar(url, { acao: 'recusado', motivo: motivo ?? '' }),
  });
  return (
    <Stack gap={1}>
      <Inline gap={1} wrap>
        {situacao === 'enviado' && <Button variant="ghost" size="sm" disabled={ocupado} onClick={() => enviar(url, { acao: 'em_conferencia' })}>Conferir</Button>}
        <Button variant="ghost" size="sm" disabled={ocupado} onClick={() => enviar(url, { acao: 'aceito' })}>Aceitar</Button>
        <Button variant="ghost" size="sm" disabled={ocupado} onClick={recusar}>Recusar</Button>
      </Inline>
      <ErroDaAcao mensagem={erro} onFechar={fecharErro} />
      {dialogo}
    </Stack>
  );
}

export function AvisosDeVencimento({ avisos }: { avisos: AvisoVencimento[] }) {
  if (avisos.length === 0) return null;
  return (
    <Card className="p-4" data-contract="avisos-vencimento" role="status">
      <Stack gap={2}>
        <Inline gap={2}><AlertTriangle className="size-4 text-warning" aria-hidden="true" /><Text weight="semibold">Documentos vencendo</Text></Inline>
        {avisos.map((a) => (
          <Inline key={a.id} justify="between" gap={2}>
            <Text size="sm">{a.nome}</Text>
            <Badge variant={a.dias < 0 ? 'danger' : 'warning'}>{a.dias < 0 ? `Venceu em ${dataBR(a.validade)}` : `Vence em ${a.dias} ${a.dias === 1 ? 'dia' : 'dias'}`}</Badge>
          </Inline>
        ))}
        <Text size="xs" tone="muted">Envie a versão nova pelo mesmo tipo. A anterior continua guardada.</Text>
      </Stack>
    </Card>
  );
}

export function FilaDeConferencia({ itens, podeEditar }: { itens: AConferir[]; podeEditar: boolean }) {
  return (
    <Card className="p-4" data-contract="a-conferir">
      <Stack gap={3}>
        <Inline gap={2}><ClipboardCheck className="size-4" aria-hidden="true" /><Text weight="semibold">Enviados pelas associadas</Text><Badge variant="neutral">{itens.length}</Badge></Inline>
        {itens.length === 0 ? (
          <Text size="sm" tone="muted">Nada esperando conferência. O que a associada enviar pelo link aparece aqui.</Text>
        ) : (
          <Stack gap={0} divider>
            {itens.map((d) => (
              <Inline key={d.id} justify="between" gap={2} wrap className="py-2">
                <Stack gap={0}>
                  <Text size="sm" weight="medium">{d.nome_tipo}{d.versao_nova ? ' · versão nova' : ''}</Text>
                  <Text size="xs" tone="muted">{d.associada} · {dataBR(d.enviado_em)}</Text>
                </Stack>
                <Inline gap={1} wrap>
                  <BadgeSituacao situacao={d.situacao} />
                  <Button variant="ghost" size="sm" asChild><a href={d.url} target="_blank" rel="noreferrer">Abrir</a></Button>
                  {podeEditar && <ConferirDocumento id={d.id} situacao={d.situacao} />}
                </Inline>
              </Inline>
            ))}
          </Stack>
        )}
      </Stack>
    </Card>
  );
}

export function ProntidaoPorEsfera({ p }: { p: Prontidao | null }) {
  if (!p) return null;
  return (
    <Card className="p-4" data-contract="prontidao-certidoes">
      <Stack gap={3}>
        <Inline justify="between" gap={2}>
          <Inline gap={2}><ShieldCheck className="size-4" aria-hidden="true" /><Text weight="semibold">Certidões em dia</Text></Inline>
          <Badge variant={p.verde ? 'success' : 'warning'}>{p.em_dia} de {p.total}</Badge>
        </Inline>
        {p.esferas.map((e) => (
          <Stack key={e.chave} gap={1}>
            <Inline justify="between" gap={2}>
              <Text size="sm" weight="medium">{e.rotulo}</Text>
              <Badge variant={e.pronta ? 'success' : 'warning'}>{e.pronta ? 'Pronta' : e.certidoes_em_dia ? `Falta tempo de CNPJ (${e.anos_exigidos} ${e.anos_exigidos === 1 ? 'ano' : 'anos'})` : 'Falta certidão'}</Badge>
            </Inline>
            {e.certidoes.map((c) => (
              <Inline key={c.tipo} gap={2}>
                {c.em_dia ? <CheckCircle2 className="size-4 text-success" aria-hidden="true" /> : <AlertTriangle className="size-4 text-warning" aria-hidden="true" />}
                <Text size="xs" tone={c.em_dia ? 'default' : 'muted'}>{c.nome}{c.validade ? ` · até ${dataBR(c.validade)}` : ''}</Text>
              </Inline>
            ))}
          </Stack>
        ))}
        <Text size="xs" tone="muted">CNPJ com {p.anos_cnpj} {p.anos_cnpj === 1 ? 'ano' : 'anos'}. Parceria pede 1 ano no município e 3 no estado e na União (Lei 13.019/2014, art. 33).</Text>
      </Stack>
    </Card>
  );
}

export function CadastrosOficiais({ itens, podeEditar }: { itens: CadastroOficial[]; podeEditar: boolean }) {
  const { erro, fecharErro, ocupado, enviar } = useAcao();
  return (
    <Card className="p-4" data-contract="cadastros-oficiais">
      <Stack gap={3}>
        <Inline justify="between" gap={2}>
          <Inline gap={2}><ListChecks className="size-4" aria-hidden="true" /><Text weight="semibold">Cadastros oficiais</Text></Inline>
          <Button variant="ghost" size="sm" asChild><Link href="/associacoes/processos">Processos</Link></Button>
        </Inline>
        <ErroDaAcao mensagem={erro} onFechar={fecharErro} />
        {itens.length === 0 ? (
          <Stack gap={2}>
            <Text size="sm" tone="muted">SIGEF, Transferegov, conselhos e utilidade pública viram processos com etapas e o que falta.</Text>
            {podeEditar && <Button size="sm" disabled={ocupado} onClick={() => enviar('/associacoes/processos/modelos/prontos', { categoria: 'cadastro_oficial' })}>Usar os modelos prontos</Button>}
          </Stack>
        ) : (
          <Stack gap={0} divider>
            {itens.map((c) => (
              <Stack key={c.modelo_id} gap={1} className="py-2">
                <Inline justify="between" gap={2}>
                  <Text size="sm" weight="medium">{c.nome}</Text>
                  {c.processo === null ? <Badge variant="neutral">Não começou</Badge>
                    : c.processo.situacao === 'concluido' ? <Badge variant="success">Concluído</Badge>
                      : <Badge variant={c.processo.atraso ? 'warning' : 'info'}>{c.processo.etapa}{c.processo.atraso ? ` · ${c.processo.atraso} dias de atraso` : ''}</Badge>}
                </Inline>
                {c.processo && c.processo.faltam.length > 0 && <Text size="xs" tone="muted">Falta: {c.processo.faltam.join(', ')}</Text>}
                <Inline gap={1}>
                  {c.processo
                    ? <Button variant="ghost" size="sm" asChild><Link href={`/associacoes/processos?ver=${c.processo.id}`}>Ver linha do tempo</Link></Button>
                    : podeEditar && <Button variant="ghost" size="sm" disabled={ocupado} aria-label={`Começar: ${c.nome}`} onClick={() => enviar('/associacoes/processos', { modelo_id: c.modelo_id })}>Começar</Button>}
                </Inline>
              </Stack>
            ))}
          </Stack>
        )}
      </Stack>
    </Card>
  );
}

export function CatalogoDeTipos({ catalogo }: { catalogo: TipoCatalogo[] }) {
  return (
    <Card className="p-4" data-contract="catalogo-tipos">
      <details>
        <summary className="min-h-11 cursor-pointer text-sm font-semibold">Tipos de documento ({catalogo.length})</summary>
        <Stack gap={0} divider className="mt-2">
          {catalogo.map((t) => (
            <Inline key={t.chave} justify="between" gap={2} wrap className="py-2">
              <Stack gap={0}>
                <Text size="sm" weight="medium">{t.nome}</Text>
                <Text size="xs" tone="muted">
                  {t.quem_envia === 'associada' ? 'Envia: a associada' : 'Envia: a associação'} · {t.formatos.map((f) => (f === 'pdf' ? 'PDF' : 'foto')).join(' ou ')} · {t.validade_dias ? `vale ${t.validade_dias} dias` : 'sem validade'}
                </Text>
              </Stack>
              {t.sensivel && <Badge variant="warning">Sensível · fica no app de saúde da pessoa</Badge>}
            </Inline>
          ))}
        </Stack>
      </details>
    </Card>
  );
}
