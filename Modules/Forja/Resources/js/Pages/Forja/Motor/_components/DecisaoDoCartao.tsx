// A decisão do dono sobre UM cartão do motor, para as telas de fora do motor: o título a receber
// (CartaoNoTitulo) e as telas do trabalho (CartoesNoTrabalho: a gaveta da venda e do orçamento, a ficha
// da OS, o orçamento da gráfica). Uma lógica só, as mesmas ações da tela do motor:
//  - a proposta mostra a mensagem exata (canal, destinatário mascarado, texto) e aprova com o hash do que
//    a pessoa viu; editar o texto manda o texto novo com o hash do texto do sistema; parquear; recusar
//    com motivo. Tudo pelo POST /forja/motor/{id}/decidir de sempre, que grava o mesmo recibo;
//  - a tarefa já decidida mostra em que pé está e o texto guardado.
// Não há lógica de envio aqui: se a mensagem mudou no caminho, o servidor recusa e o erro aparece no cartão.

import { Link, router, usePage } from '@inertiajs/react';
import { useId, useState, type ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { nomeLegivel } from '@/Lib/nome-legivel';
import { Button } from '@/Components/ui/button';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Textarea } from '@/Components/ui/textarea';
import { ROTULO_TOM, VARIANTE_ESTADO, type Cartao, type MotivoRecusa } from './tipos';

export type DecisaoDoCartaoProps = {
  c: Cartao;
  envioLigado: boolean;
  motivos: MotivoRecusa[];
  /** Chamado depois de cada decisão (deu certo ou não), para a tela reler o cartão. */
  onDecidido: () => void;
  /** Linha pequena acima do título do cartão. */
  sobretitulo?: ReactNode;
  /** Aviso logo abaixo do título (ex.: a cobrança inclui outros títulos). */
  nota?: ReactNode;
  /** `data-contract` do cartão, para cada tela ter o seu. */
  contrato?: string;
  /** `data-testid` do cartão. */
  testId?: string;
};

export default function DecisaoDoCartao({
  c,
  envioLigado,
  motivos,
  onDecidido,
  sobretitulo = 'Sugestão da Jana',
  nota,
  contrato = 'cartao-que-decide',
  testId,
}: DecisaoDoCartaoProps) {
  const base = useId();
  const erros = (usePage().props as { errors?: Record<string, string> }).errors ?? {};
  const erroDaqui = erros.tarefa === String(c.id) ? erros.decisao : null;

  const m = c.mensagem;
  const proposta = c.status === 'proposta';
  const pronta = proposta && m?.status === 'pronto' && !!m.texto && !!m.hash;
  // Proposta interna: só para ler. O hash vai junto, senão o servidor recusa ("a mensagem mudou").
  const rascunho = proposta && m?.status === 'rascunho' && !!m.texto && !!m.hash;
  const escolhendo = proposta && m?.status === 'escolher_destinatario';
  const [editando, setEditando] = useState(false);
  const [texto, setTexto] = useState(m?.texto ?? '');
  const editada = pronta && texto.trim() !== (m?.texto ?? '').trim();

  const [recusando, setRecusando] = useState(false);
  const [motivoTipo, setMotivoTipo] = useState('');
  const [detalheRecusa, setDetalheRecusa] = useState('');
  const [enviando, setEnviando] = useState(false);

  const decidir = (decisao: 'aprovar' | 'parquear' | 'recusar') => {
    setEnviando(true);
    router.post(
      `/forja/motor/${c.id}/decidir`,
      {
        decisao,
        motivo: decisao === 'recusar' ? detalheRecusa : null,
        motivo_tipo: decisao === 'recusar' ? motivoTipo || null : null,
        preparado_hash: decisao === 'aprovar' && (pronta || rascunho) ? m!.hash : null,
        mensagem: decisao === 'aprovar' && editada ? texto : null,
      },
      {
        // A tela de fora continua igual: só o aviso e os erros voltam, e o cartão é relido.
        preserveState: true,
        preserveScroll: true,
        only: ['flash', 'errors'],
        onFinish: () => {
          setEnviando(false);
          onDecidido();
        },
      },
    );
  };

  const estado = c.estado;
  const precisaNota = motivoTipo === '' || motivoTipo === 'outro';
  const podeRecusar = motivoTipo !== '' && (!precisaNota || detalheRecusa.trim().length >= 3);
  // Recado a pessoa (fornecedor, funcionário): vale a chave do tipo da pessoa, não a do cliente.
  const vaiSair = pronta && !!m!.na_lista && (m!.para ? m!.envio_ligado === true : envioLigado);
  const rotuloAprovar = rascunho ? 'Aprovar e guardar o rascunho' : vaiSair ? 'Aprovar e mandar' : 'Aprovar';

  return (
    <Stack
      gap={2}
      align="stretch"
      data-contract={contrato}
      data-situacao="cartao"
      data-tarefa={c.id}
      data-testid={testId}
      className="rounded-[8px] border border-border px-3 py-2.5"
    >
      <Inline wrap align="start" justify="between" gap={2}>
        <div className="min-w-0">
          <div className="text-[10.5px] uppercase tracking-widest text-muted-foreground font-medium">{sobretitulo}</div>
          <div className="text-[13px] font-semibold text-foreground leading-snug">{nomeLegivel(c.titulo)}</div>
        </div>
        {estado && (
          <Badge variant={proposta ? 'info' : (VARIANTE_ESTADO[estado.chave] ?? 'neutral')}>{estado.rotulo}</Badge>
        )}
      </Inline>

      {nota}

      {!proposta && estado && (estado.detalhe || estado.proximo) && (
        <div className="text-[12px] space-y-0.5">
          {estado.detalhe && <p className="text-foreground">{estado.detalhe}</p>}
          {estado.proximo && <p className="text-muted-foreground">{estado.proximo}</p>}
        </div>
      )}

      {m && (
        <div data-contract="mensagem-exata" className="space-y-1.5 rounded-md bg-muted/50 p-2.5 text-[12.5px]">
          {m.texto ? (
            <>
              <p className="text-[11px] text-muted-foreground">
                {m.status === 'registro' ? 'Texto guardado na tarefa. ' : ''}
                {m.destinatario?.nome ? (
                  <>
                    {m.canal} para <span className="font-medium text-foreground">{nomeLegivel(m.destinatario.nome)}</span>
                    {m.destinatario.celular ? `, ${m.destinatario.celular}` : ''}
                    {m.tom && m.tom !== 'padrao' ? `, tom ${ROTULO_TOM[m.tom]?.toLowerCase() ?? m.tom}` : ''}
                  </>
                ) : (
                  rascunho && `${m.canal ?? 'Rascunho interno'}. Nada sai da empresa. Quem aplica é você.`
                )}
              </p>
              {pronta && editando ? (
                <>
                  <Textarea
                    value={texto}
                    maxLength={m.limite ?? 1000}
                    rows={7}
                    onChange={(e) => setTexto(e.target.value)}
                    aria-label="Texto da mensagem"
                  />
                  <p className="text-[11px] text-muted-foreground">
                    O valor e o destinatário vêm do sistema e não mudam.
                    {m.marca_link ? ` Mantenha ${m.marca_link}: ele vira o link de pagamento.` : ''} Não coloque outro valor em R$.
                  </p>
                </>
              ) : (
                <p className="whitespace-pre-line">{pronta ? texto : m.texto}</p>
              )}
              {pronta && (
                <Inline wrap gap={2}>
                  <Button size="sm" variant="ghost" onClick={() => setEditando((e) => !e)}>
                    {editando ? 'Pronto' : 'Editar o texto'}
                  </Button>
                  {editada && (
                    <Button size="sm" variant="ghost" onClick={() => setTexto(m.texto ?? '')}>
                      Voltar ao texto do sistema
                    </Button>
                  )}
                  {editada && <Badge variant="info">Texto seu</Badge>}
                </Inline>
              )}
            </>
          ) : (
            <p className="text-[11.5px] text-muted-foreground">{m.motivo ?? 'A mensagem não ficou pronta.'}</p>
          )}
        </div>
      )}

      {proposta && estado?.proximo && (
        <p data-contract="proximo-passo" className="text-[12px] text-muted-foreground">
          {estado.proximo}
        </p>
      )}

      {erroDaqui && (
        <p role="alert" className="text-[12px] text-destructive">
          {erroDaqui}
        </p>
      )}

      {proposta &&
        (recusando ? (
          <div data-contract="recusa" className="space-y-2 text-[12.5px]">
            <p className="text-[12px] font-medium">Por que não?</p>
            <RadioGroup value={motivoTipo} onValueChange={setMotivoTipo} aria-label="Motivo da recusa">
              {motivos.map((mo) => (
                <Inline key={mo.chave} asChild gap={2}>
                  <label htmlFor={`${base}-motivo-${mo.chave}`}>
                    <RadioGroupItem id={`${base}-motivo-${mo.chave}`} value={mo.chave} />
                    {mo.rotulo}
                  </label>
                </Inline>
              ))}
            </RadioGroup>
            {motivoTipo === 'valor_errado' && (
              <p className="text-[11px] text-muted-foreground">Os títulos ficam marcados para conferir o valor.</p>
            )}
            <Textarea
              value={detalheRecusa}
              onChange={(e) => setDetalheRecusa(e.target.value)}
              placeholder={precisaNota ? 'Conte o motivo. Ele ensina o motor.' : 'Quer contar mais? (opcional)'}
              aria-label="Detalhe da recusa"
            />
            <Inline gap={2}>
              <Button size="sm" variant="destructive" disabled={enviando || !podeRecusar} onClick={() => decidir('recusar')}>
                Recusar
              </Button>
              <Button size="sm" variant="ghost" onClick={() => setRecusando(false)}>
                Voltar
              </Button>
            </Inline>
          </div>
        ) : (
          <Inline wrap gap={2}>
            <Button size="sm" disabled={enviando || escolhendo || (pronta && texto.trim() === '')} onClick={() => decidir('aprovar')}>
              {rotuloAprovar}
            </Button>
            <Button size="sm" variant="outline" disabled={enviando} onClick={() => decidir('parquear')}>
              Deixar para depois
            </Button>
            <Button size="sm" variant="ghost" disabled={enviando} onClick={() => setRecusando(true)}>
              Recusar
            </Button>
          </Inline>
        ))}

      <Link href="/forja/motor" className="inline-block text-[11.5px] text-muted-foreground underline-offset-2 hover:underline">
        Ver todas as propostas do motor
      </Link>
    </Stack>
  );
}
