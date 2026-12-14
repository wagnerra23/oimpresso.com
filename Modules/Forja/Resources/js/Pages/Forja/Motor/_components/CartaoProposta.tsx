// Cartão de uma proposta do motor. Quando a ação fala com o cliente, mostra a mensagem
// exata (canal, destinatário com o celular mascarado e o texto). O dono pode editar o
// texto; valor e destinatário vêm do sistema. Aprovar manda o hash do que ele viu: se a
// mensagem mudou no caminho (um título foi pago), o servidor recusa e pede para conferir.
// No pé, "Próximo passo": o que o dono faz neste cartão, dito pelo servidor (EstadoDoCartao).
// O mesmo cartão serve ao recado a fornecedor, funcionário ou parceiro (onda B): mostra para quem,
// o texto todo do dono para editar, a chave do tipo da pessoa e, quando a conversa achou mais de
// uma pessoa, a escolha antes de aprovar. Na onda D, os recados que nascem das fontes (pedir
// prorrogação ao fornecedor, avisar o contador) usam o mesmo bloco, com os valores travados; e as
// propostas internas (preço do orçamento ou do produto, lista de ligação) mostram o rascunho exato,
// só para ler: aprovar guarda o rascunho, nada sai da empresa e nenhum preço muda sozinho.

import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Segmented } from '@/Components/ui/segmented';
import { Textarea } from '@/Components/ui/textarea';
import {
  ACAO_RECADO,
  ACOES_DE_COBRANCA,
  brl,
  pct,
  ROTULO_OBJETIVO,
  ROTULO_TOM,
  type Candidato,
  type Cartao,
  type ItemDoLote,
  type MotivoRecusa,
} from './tipos';
import MotivoDoNao from './MotivoDoNao';
import JeitoNoCartao from './JeitoNoCartao';
import CodigoNoWhatsapp from './CodigoNoWhatsapp';

const AVISO: Record<string, { rotulo: string; variant: 'danger' | 'warning' | 'neutral' }> = {
  imediato: { rotulo: 'Aviso na hora', variant: 'danger' },
  resumo: { rotulo: 'No resumo do dia', variant: 'warning' },
  lista: { rotulo: 'Só na lista', variant: 'neutral' },
};

type Props = {
  c: Cartao;
  // Realce rápido quando o dono chega aqui por um botão da conversa.
  destacado?: boolean;
  envioLigado: boolean;
  motivos: MotivoRecusa[];
  selecionado: boolean;
  onSelecionar: (id: number, item: ItemDoLote | null) => void;
};

export default function CartaoProposta({ c, destacado = false, envioLigado, motivos, selecionado, onSelecionar }: Props) {
  const props = usePage().props as { errors?: Record<string, string>; memoria?: { ja_falei_dias?: number } };
  const erros = props.errors ?? {};
  const erroDaqui = erros.tarefa === String(c.id) ? erros.decisao : null;

  const m = c.mensagem;
  const recado = c.acao === ACAO_RECADO;
  // Recado a pessoa (o pedido na conversa ou o que nasce de uma fonte): vale a chave do tipo da pessoa.
  const aPessoa = recado || !!m?.para;
  const escolhendo = m?.status === 'escolher_destinatario';
  const pronta = m?.status === 'pronto' && !!m.texto && !!m.hash;
  const rascunho = m?.status === 'rascunho' && !!m.texto && !!m.hash;
  const [editando, setEditando] = useState(false);
  const [texto, setTexto] = useState(m?.texto ?? '');
  const editada = pronta && texto.trim() !== (m?.texto ?? '').trim();

  const [recusando, setRecusando] = useState(false);
  const [enviando, setEnviando] = useState(false);
  // Por quantos dias o "já falei" segura (memória do gerente, onda C).
  const diasJaFalei = props.memoria?.ja_falei_dias ?? 7;

  // Se o dono edita um cartão já escolhido para o lote, o lote leva o texto novo.
  useEffect(() => {
    if (selecionado && pronta) {
      onSelecionar(c.id, { tarefa: c.id, preparado_hash: m!.hash!, mensagem: editada ? texto : null });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [texto]);

  const decidir = (decisao: 'aprovar' | 'parquear' | 'recusar', motivoTipo: string | null = null, nota = '') => {
    setEnviando(true);
    router.post(
      `/forja/motor/${c.id}/decidir`,
      {
        decisao,
        motivo: decisao === 'recusar' && nota.trim() !== '' ? nota : null,
        motivo_tipo: decisao === 'recusar' ? motivoTipo : null,
        preparado_hash: decisao === 'aprovar' && (pronta || rascunho) ? m!.hash : null,
        mensagem: decisao === 'aprovar' && editada ? texto : null,
      },
      { preserveScroll: true, onFinish: () => setEnviando(false) },
    );
  };

  const regraCliente = (tipo: 'nao_cobrar' | 'tom', valor: string | null) => {
    if (!c.cliente_id) return;
    router.post('/forja/motor/regras-cliente', { contato_id: c.cliente_id, tipo, valor }, { preserveScroll: true });
  };

  const aviso = c.aviso ? AVISO[c.aviso] : null;
  const hist = c.detalhe.historico;
  // Recado: vale a chave do tipo da pessoa; cobrança: a chave do envio ao cliente.
  const ligado = aPessoa ? m?.envio_ligado === true : envioLigado;
  const vaiSair = pronta && m!.na_lista && ligado;

  const rotuloAprovar = rascunho
    ? 'Aprovar e guardar o rascunho'
    : !pronta
      ? 'Aprovar'
      : vaiSair
        ? 'Aprovar e mandar'
        : m!.na_lista
          ? 'Aprovar (envio desligado)'
          : 'Aprovar (não manda mensagem)';

  return (
    <Card
      data-contract="cartao-proposta"
      data-testid={`motor-proposta-${c.id}`}
      className={destacado ? 'ring-2 ring-primary' : undefined}
    >
      <CardHeader className="pb-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            {pronta && (
              <Checkbox
                id={`motor-lote-${c.id}`}
                checked={selecionado}
                aria-label="Escolher para aprovar junto"
                onCheckedChange={(v) =>
                  onSelecionar(c.id, v === true ? { tarefa: c.id, preparado_hash: m!.hash!, mensagem: editada ? texto : null } : null)
                }
              />
            )}
            <CardTitle className="text-base">{c.titulo}</CardTitle>
          </div>
          <div className="flex flex-wrap items-center gap-1">
            <Badge variant="neutral">{ROTULO_OBJETIVO[c.objetivo] ?? c.objetivo}</Badge>
            {aviso && <Badge variant={aviso.variant}>{aviso.rotulo}</Badge>}
          </div>
        </div>
      </CardHeader>
      <CardContent className="space-y-3 text-sm">
        {!recado && (
          <dl className="grid grid-cols-2 gap-x-4 gap-y-1 sm:grid-cols-4">
            <div>
              <dt className="text-xs text-muted-foreground">Em jogo</dt>
              <dd className="font-medium">{brl(c.rs_em_jogo)}</dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Chance de dar certo</dt>
              <dd className="font-medium">{pct(c.chance)}</dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Atraso</dt>
              <dd className="font-medium">
                {c.detalhe.maior_atraso_dias != null ? `${c.detalhe.maior_atraso_dias} dias` : '-'}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Seu tempo</dt>
              <dd className="font-medium">{c.minutos} min</dd>
            </div>
          </dl>
        )}

        {m && (
          <div data-contract="mensagem-exata" className="space-y-2 rounded-md border border-border p-3">
            {pronta ? (
              <>
                <p className="text-xs text-muted-foreground">
                  {m.canal} para {m.para_rotulo ? `${m.para_rotulo.toLowerCase()} ` : ''}
                  <span className="font-medium text-foreground">{m.destinatario?.nome}</span>
                  {m.destinatario?.celular ? ` · ${m.destinatario.celular}` : ''}
                  {m.tom && m.tom !== 'padrao' ? ` · tom ${ROTULO_TOM[m.tom]?.toLowerCase() ?? m.tom}` : ''}
                </p>
                {editando ? (
                  <>
                    <Textarea
                      value={texto}
                      maxLength={m.limite ?? 1000}
                      rows={8}
                      onChange={(e) => setTexto(e.target.value)}
                      aria-label="Texto da mensagem"
                    />
                    {m.livre ? (
                      <p className="text-xs text-muted-foreground">
                        O texto é todo seu. A pessoa não muda aqui: para mandar a outra, peça de novo na conversa.
                      </p>
                    ) : (
                      <p className="text-xs text-muted-foreground">
                        O valor e o destinatário vêm do sistema e não mudam.
                        {m.marca_link ? ` Mantenha ${m.marca_link}: ele vira o link de pagamento.` : ''} Não coloque outro
                        valor em R$.
                      </p>
                    )}
                  </>
                ) : (
                  <p className="whitespace-pre-line">{texto}</p>
                )}
                {!editada && <JeitoNoCartao jeito={m.jeito} />}
                <div className="flex flex-wrap items-center gap-2">
                  <Button size="sm" variant="ghost" onClick={() => setEditando((e) => !e)}>
                    {editando ? 'Pronto' : 'Editar o texto'}
                  </Button>
                  {editada && (
                    <Button size="sm" variant="ghost" onClick={() => setTexto(m.texto ?? '')}>
                      Voltar ao texto do sistema
                    </Button>
                  )}
                  {editada && <Badge variant="info">Texto seu</Badge>}
                  {!m.na_lista && <Badge variant="neutral">Esta ação ainda não manda mensagem</Badge>}
                  {aPessoa && !ligado && <Badge variant="neutral">Envio a {m.para_rotulo?.toLowerCase() ?? 'esta pessoa'} desligado</Badge>}
                </div>
              </>
            ) : rascunho ? (
              <Stack gap={2} data-contract="rascunho-interno">
                <Inline gap={2}>
                  <Badge variant="info">{m.canal ?? 'Rascunho interno'}</Badge>
                  <span className="text-xs text-muted-foreground">Nada sai da empresa. Quem aplica é você.</span>
                </Inline>
                <p className="whitespace-pre-line">{m.texto}</p>
              </Stack>
            ) : escolhendo ? (
              <EscolhaDaPessoa tarefa={c.id} motivo={m.motivo ?? null} candidatos={m.candidatos ?? []} />
            ) : (
              <p className="text-xs text-muted-foreground">{m.motivo ?? 'A mensagem não ficou pronta.'}</p>
            )}
          </div>
        )}

        {!recado && (
          <details className="text-xs text-muted-foreground">
            <summary className="cursor-pointer">Por que está nesta posição</summary>
            <p className="mt-1">{c.conta}</p>
            <p className="mt-1">
              {c.detalhe.fonte_chance}
              {hist && hist.tentativas > 0 ? ` (${hist.sucessos} de ${hist.tentativas} cobranças parecidas renderam)` : ''}
            </p>
          </details>
        )}

        {c.cliente_id && ACOES_DE_COBRANCA.includes(c.acao) && (
          <details data-contract="regras-do-cliente" className="text-xs">
            <summary className="cursor-pointer text-muted-foreground">Regras para {c.cliente ?? 'este cliente'}</summary>
            <div className="mt-2 flex flex-wrap items-center gap-3">
              <span className="text-muted-foreground">Tom das mensagens:</span>
              <Segmented
                value={m?.tom ?? 'padrao'}
                onValueChange={(v) => regraCliente('tom', v)}
                options={Object.entries(ROTULO_TOM).map(([value, label]) => ({ value, label }))}
              />
              <Button size="sm" variant="outline" onClick={() => regraCliente('nao_cobrar', null)}>
                Não cobrar este cliente
              </Button>
            </div>
          </details>
        )}

        {c.estado?.proximo && (
          <p data-contract="proximo-passo" className="text-xs">
            <span className="font-medium">Próximo passo:</span> {c.estado.proximo}
          </p>
        )}

        {/* Onda E: a tela do módulo onde o dono faz o que o cartão propõe. Só link interno. */}
        {c.tela && c.tela.href.startsWith('/') && (
          <p data-contract="tela-do-cartao" className="text-xs">
            <Link href={c.tela.href} className="font-medium text-primary underline-offset-2 hover:underline">
              {c.tela.rotulo}
            </Link>
          </p>
        )}

        {c.status === 'proposta' && <CodigoNoWhatsapp codigo={c.codigo} />}

        {erroDaqui && (
          <p role="alert" className="text-xs text-destructive">
            {erroDaqui}
          </p>
        )}

        {recusando ? (
          <div data-contract="recusa">
            <MotivoDoNao
              c={c}
              motivos={motivos}
              enviando={enviando}
              diasJaFalei={diasJaFalei}
              onRecusar={(tipo, nota) => decidir('recusar', tipo, nota)}
              onVoltar={() => setRecusando(false)}
            />
          </div>
        ) : (
          <div className="flex flex-wrap gap-2">
            <Button
              size="sm"
              disabled={enviando || escolhendo || (pronta && texto.trim() === '')}
              onClick={() => decidir('aprovar')}
            >
              {rotuloAprovar}
            </Button>
            <Button size="sm" variant="outline" disabled={enviando} onClick={() => decidir('parquear')}>
              Parquear
            </Button>
            <Button size="sm" variant="ghost" disabled={enviando} onClick={() => setRecusando(true)}>
              Recusar
            </Button>
          </div>
        )}
      </CardContent>
    </Card>
  );
}

// A conversa achou mais de uma pessoa com o nome: o dono escolhe para quem vai antes de aprovar.
// Escolher só define a pessoa (o servidor confere se ela é uma das opções); nada sai daqui.
function EscolhaDaPessoa({ tarefa, motivo, candidatos }: { tarefa: number; motivo: string | null; candidatos: Candidato[] }) {
  const [escolha, setEscolha] = useState('');
  const [salvando, setSalvando] = useState(false);

  const mandar = () => {
    const [tipo, id] = escolha.split(':');
    setSalvando(true);
    router.post(
      `/forja/motor/${tarefa}/destinatario`,
      { tipo, pessoa_id: Number(id) },
      { preserveScroll: true, onFinish: () => setSalvando(false) },
    );
  };

  return (
    <Stack gap={2} data-contract="escolher-destinatario">
      <p className="text-xs font-medium">{motivo ?? 'Escolha para quem vai a mensagem.'}</p>
      <RadioGroup value={escolha} onValueChange={setEscolha} aria-label="Para quem vai a mensagem">
        {candidatos.map((p) => (
          <label key={`${p.tipo}:${p.id}`} htmlFor={`motor-pessoa-${tarefa}-${p.tipo}-${p.id}`}>
            <Inline gap={2}>
              <RadioGroupItem id={`motor-pessoa-${tarefa}-${p.tipo}-${p.id}`} value={`${p.tipo}:${p.id}`} />
              <span>{p.nome}</span>
              <Badge variant="neutral">{p.rotulo}</Badge>
            </Inline>
          </label>
        ))}
      </RadioGroup>
      <Inline gap={2}>
        <Button size="sm" variant="outline" disabled={salvando || escolha === ''} onClick={mandar}>
          Mandar para esta pessoa
        </Button>
      </Inline>
    </Stack>
  );
}
