// Cartão de uma proposta do motor. Quando a ação fala com o cliente, mostra a mensagem
// exata (canal, destinatário com o celular mascarado e o texto). O dono pode editar o
// texto; valor e destinatário vêm do sistema. Aprovar manda o hash do que ele viu: se a
// mensagem mudou no caminho (um título foi pago), o servidor recusa e pede para conferir.
// Acima dos botões, "Próximo passo": o que o dono faz neste cartão, dito pelo servidor (EstadoDoCartao);
// é ali que ele lê que o envio está desligado. A chance, o tempo e a conta ficam em "Ver detalhes".
// O mesmo cartão serve ao recado a fornecedor, funcionário ou parceiro (onda B): mostra para quem,
// o texto todo do dono para editar, a chave do tipo da pessoa e, quando a conversa achou mais de
// uma pessoa, a escolha antes de aprovar. Na onda D, os recados que nascem das fontes (pedir
// prorrogação ao fornecedor, avisar o contador) usam o mesmo bloco, com os valores travados; e as
// propostas internas (preço do orçamento ou do produto, lista de ligação) mostram o rascunho exato,
// só para ler: aprovar guarda o rascunho, nada sai da empresa e nenhum preço muda sozinho.

import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Segmented } from '@/Components/ui/segmented';
import { Textarea } from '@/Components/ui/textarea';
import {
  ACOES_DE_COBRANCA,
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
import { ChevronRight } from 'lucide-react';
import { nomeLegivel } from '@/Lib/nome-legivel';
import TopoDoCartao from './TopoDoCartao';
import { useDecisao } from './useDecisao';

const AVISO: Record<string, string> = {
  imediato: 'aviso na hora',
  resumo: 'no resumo do dia',
  lista: 'só na lista',
};

type Props = {
  c: Cartao;
  // Realce rápido quando o dono chega aqui por um botão da conversa.
  destacado?: boolean;
  envioLigado: boolean;
  motivos: MotivoRecusa[];
  selecionado?: boolean;
  // Sem isto o cartão não entra em lote: a caixa de escolher some.
  onSelecionar?: (id: number, item: ItemDoLote | null) => void;
};

export default function CartaoProposta({ c, destacado = false, envioLigado, motivos, selecionado = false, onSelecionar }: Props) {
  const {
    m, recado, escolhendo, pronta, rascunho, texto, setTexto, editada, enviando, vaiSair,
    podeAprovar, erro: erroDaqui, diasJaFalei, decidir,
  } = useDecisao(c, envioLigado);
  const [editando, setEditando] = useState(false);
  const [recusando, setRecusando] = useState(false);

  // Se o dono edita um cartão já escolhido para o lote, o lote leva o texto novo.
  useEffect(() => {
    if (selecionado && pronta && onSelecionar) {
      onSelecionar(c.id, { tarefa: c.id, preparado_hash: m!.hash!, mensagem: editada ? texto : null });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [texto]);

  const regraCliente = (tipo: 'nao_cobrar' | 'tom', valor: string | null) => {
    if (!c.cliente_id) return;
    router.post('/forja/motor/regras-cliente', { contato_id: c.cliente_id, tipo, valor }, { preserveScroll: true });
  };

  const aviso = c.aviso ? AVISO[c.aviso] : null;
  const hist = c.detalhe.historico;
  const rotuloAprovar = rascunho ? 'Aprovar e guardar o rascunho' : vaiSair ? 'Aprovar e mandar' : 'Aprovar';

  return (
    <Stack
      gap={3}
      align="stretch"
      data-contract="cartao-proposta"
      data-testid={`motor-proposta-${c.id}`}
      className={`rounded-[12px] border border-border bg-card p-4 text-sm ${destacado ? 'ring-2 ring-primary' : ''}`}
    >
      <TopoDoCartao
        c={c}
        antes={
          pronta && onSelecionar ? (
            <Checkbox
              id={`motor-lote-${c.id}`}
              className="mt-0.5"
              checked={selecionado}
              aria-label="Escolher para aprovar junto"
              onCheckedChange={(v) =>
                onSelecionar(c.id, v === true ? { tarefa: c.id, preparado_hash: m!.hash!, mensagem: editada ? texto : null } : null)
              }
            />
          ) : undefined
        }
      />

      {m && escolhendo && <EscolhaDaPessoa tarefa={c.id} motivo={m.motivo ?? null} candidatos={m.candidatos ?? []} />}
      {m && !escolhendo && (
        <div data-contract="mensagem-exata" className="overflow-hidden rounded-[8px] border border-border">
          {pronta || rascunho ? (
            <>
              {/* Para quem vai, separado do texto que sai: a pessoa confere um e depois o outro. */}
              <p className="border-b border-border bg-muted px-3.5 py-2 text-xs text-muted-foreground">
                {rascunho ? (
                  <span data-contract="rascunho-interno">{m.canal ?? 'Rascunho interno'}. Nada sai da empresa. Quem aplica é você.</span>
                ) : (
                  <>
                    {m.canal} para {m.para_rotulo ? `${m.para_rotulo.toLowerCase()} ` : ''}
                    <span className="font-medium text-foreground">{nomeLegivel(m.destinatario?.nome ?? '')}</span>
                    {m.destinatario?.celular ? `, ${m.destinatario.celular}` : ''}
                    {m.tom && m.tom !== 'padrao' ? `, tom ${ROTULO_TOM[m.tom]?.toLowerCase() ?? m.tom}` : ''}
                  </>
                )}
              </p>
              <Stack gap={2} align="stretch" className="px-3.5 py-3">
                {pronta && editando ? (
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
                  <p className="whitespace-pre-line break-words tabular-nums">{rascunho ? m.texto : texto}</p>
                )}
                {pronta && !editada && <JeitoNoCartao jeito={m.jeito} />}
                {editada && (
                  <Inline wrap gap={2}>
                    <Badge variant="info">Texto seu</Badge>
                    <Button size="sm" variant="ghost" onClick={() => setTexto(m.texto ?? '')}>
                      Voltar ao texto do sistema
                    </Button>
                  </Inline>
                )}
              </Stack>
            </>
          ) : (
            <p className="px-3.5 py-3 text-xs text-muted-foreground">{m.motivo ?? 'A mensagem não ficou pronta.'}</p>
          )}
        </div>
      )}

      {c.estado?.proximo && (
        <p data-contract="proximo-passo" className="text-xs text-muted-foreground">
          Próximo passo: {c.estado.proximo}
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
        <Inline wrap gap={2} className="-mx-4 border-t border-border px-4 pt-3">
          <Button
            size="sm"
            disabled={!podeAprovar}
            onClick={() => decidir('aprovar')}
          >
            {rotuloAprovar}
          </Button>
          {pronta && (
            <Button size="sm" variant="outline" onClick={() => setEditando((e) => !e)}>
              {editando ? 'Pronto' : 'Editar o texto'}
            </Button>
          )}
          <Button size="sm" variant="ghost" disabled={enviando} onClick={() => decidir('parquear')}>
            Deixar para depois
          </Button>
          <Button size="sm" variant="ghost" className="text-muted-foreground sm:ml-auto" disabled={enviando} onClick={() => setRecusando(true)}>
            Recusar
          </Button>
        </Inline>
      )}

      <details data-contract="detalhes-do-cartao" className="group text-xs text-muted-foreground">
        <Inline asChild gap={1} className="w-fit cursor-pointer list-none hover:text-foreground [&::-webkit-details-marker]:hidden">
          <summary>
            <ChevronRight aria-hidden className="h-3.5 w-3.5 transition-transform group-open:rotate-90" />
            Ver detalhes
          </summary>
        </Inline>
        <Stack gap={1} className="pl-[18px] pt-1">
          {!recado && (
            <>
              <p>
                Chance de dar certo: {pct(c.chance)}. {c.detalhe.fonte_chance}
                {hist && hist.tentativas > 0 ? ` (${hist.sucessos} de ${hist.tentativas} cobranças parecidas renderam)` : ''}
              </p>
              {c.conta && <p>Por que está nesta posição: {c.conta}</p>}
            </>
          )}
          <p>
            {[ROTULO_OBJETIVO[c.objetivo] ?? c.objetivo, aviso, `${c.minutos} min do seu tempo`].filter(Boolean).join(' · ')}
          </p>
          {c.status === 'proposta' && <CodigoNoWhatsapp codigo={c.codigo} />}
          {c.cliente_id && ACOES_DE_COBRANCA.includes(c.acao) && (
            <Stack gap={0} data-contract="regras-do-cliente" className="pt-1">
              <p>Regras para {nomeLegivel(c.cliente ?? 'este cliente')}</p>
              <Inline wrap gap={3} className="mt-2">
                <span className="text-muted-foreground">Tom das mensagens:</span>
                <Segmented
                  value={m?.tom ?? 'padrao'}
                  onValueChange={(v) => regraCliente('tom', v)}
                  options={Object.entries(ROTULO_TOM).map(([value, label]) => ({ value, label }))}
                />
                <Button size="sm" variant="outline" onClick={() => regraCliente('nao_cobrar', null)}>
                  Não cobrar este cliente
                </Button>
              </Inline>
            </Stack>
          )}
        </Stack>
      </details>
    </Stack>
  );
}

// A conversa achou mais de uma pessoa com o nome: o dono escolhe para quem vai antes de aprovar.
// Escolher só define a pessoa (o servidor confere se ela é uma das opções); nada sai daqui.
export function EscolhaDaPessoa({ tarefa, motivo, candidatos }: { tarefa: number; motivo: string | null; candidatos: Candidato[] }) {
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
