// Cartão do motor dentro de um título a receber, para telas de fora do motor (a Visão
// Unificada do financeiro). Busca GET /forja/motor/titulo/{id}/cartao e mostra, compacto:
//  - a proposta pendente, com a mensagem exata, e as ações de sempre (aprovar com o texto
//    visto, editar o texto, parquear, recusar com motivo), pelo mesmo POST /forja/motor/{id}/decidir;
//  - a tarefa já decidida, com o estado (esperando o cliente, resolvido, parado...);
//  - "O motor não cobra este título" quando a conferência segura a cobrança, com link para ela.
// Quem não é dono recebe 403 e o cartão some. Não há lógica de envio aqui: aprovar manda o hash do
// que a pessoa viu, e o servidor recusa se a mensagem mudou no caminho.

import { Link, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Textarea } from '@/Components/ui/textarea';
import { brl, ROTULO_TOM, VARIANTE_ESTADO, type Cartao, type MotivoRecusa } from './tipos';

type MotivoSuspeito = { motivo: string; rotulo: string; explicacao: string };

export type CartaoDoTitulo = {
  titulo_id: number;
  situacao: 'cartao' | 'suspeito' | 'vazio';
  cartao: Cartao | null;
  outros_titulos: number;
  suspeito: { motivos: MotivoSuspeito[]; href: string } | null;
  envio_ligado: boolean;
  motivos_recusa: MotivoRecusa[];
};

async function buscarCartao(tituloId: number, sinal: AbortSignal): Promise<CartaoDoTitulo | null> {
  const r = await fetch(`/forja/motor/titulo/${tituloId}/cartao`, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    signal: sinal,
  });
  // 403 (não é dono), 404 (título de outra empresa) ou sessão vencida: o cartão some.
  if (!r.ok) return null;
  return (await r.json().catch(() => null)) as CartaoDoTitulo | null;
}

const juntar = (itens: string[]) =>
  itens.length <= 1 ? (itens[0] ?? '') : `${itens.slice(0, -1).join(', ')} e ${itens[itens.length - 1]}`;

export default function CartaoNoTitulo({ tituloId }: { tituloId: number }) {
  const [dados, setDados] = useState<CartaoDoTitulo | null>(null);
  const [versao, setVersao] = useState(0);
  const recarregar = useCallback(() => setVersao((v) => v + 1), []);

  // Outro título: some o cartão anterior na hora. Releitura do mesmo título: troca sem piscar.
  useEffect(() => setDados(null), [tituloId]);

  useEffect(() => {
    const ctrl = new AbortController();
    buscarCartao(tituloId, ctrl.signal)
      .then((d) => setDados(d))
      .catch((e: unknown) => {
        if (!(e instanceof DOMException && e.name === 'AbortError')) setDados(null);
      });
    return () => ctrl.abort();
  }, [tituloId, versao]);

  if (!dados || dados.situacao === 'vazio') return null;

  if (dados.situacao === 'suspeito' && dados.suspeito) {
    const motivos = dados.suspeito.motivos;
    return (
      <div
        data-contract="cartao-no-titulo"
        data-situacao="suspeito"
        className="rounded-md px-3 py-2.5 ring-1 ring-inset ring-warning/30 bg-warning/10 space-y-1.5"
      >
        <p className="text-[13px] font-semibold text-foreground">
          O motor não cobra este título: {juntar(motivos.map((m) => m.rotulo.toLowerCase()))}.
        </p>
        <ul className="space-y-1 text-[11.5px] text-muted-foreground">
          {motivos.map((m) => (
            <li key={m.motivo}>{m.explicacao}</li>
          ))}
        </ul>
        <Link href={dados.suspeito.href} className="inline-block text-[12px] font-medium text-primary underline-offset-2 hover:underline">
          Abrir a conferência das cobranças
        </Link>
      </div>
    );
  }

  if (!dados.cartao) return null;
  return (
    <CartaoCompacto
      key={`${dados.cartao.id}-${dados.cartao.status}-${dados.cartao.mensagem?.hash ?? ''}`}
      c={dados.cartao}
      outros={dados.outros_titulos}
      envioLigado={dados.envio_ligado}
      motivos={dados.motivos_recusa}
      onDecidido={recarregar}
    />
  );
}

type PropsCompacto = {
  c: Cartao;
  outros: number;
  envioLigado: boolean;
  motivos: MotivoRecusa[];
  onDecidido: () => void;
};

function CartaoCompacto({ c, outros, envioLigado, motivos, onDecidido }: PropsCompacto) {
  const erros = (usePage().props as { errors?: Record<string, string> }).errors ?? {};
  const erroDaqui = erros.tarefa === String(c.id) ? erros.decisao : null;

  const m = c.mensagem;
  const proposta = c.status === 'proposta';
  const pronta = proposta && m?.status === 'pronto' && !!m.texto && !!m.hash;
  const [editando, setEditando] = useState(false);
  const [texto, setTexto] = useState(m?.texto ?? '');
  const editada = pronta && texto.trim() !== (m?.texto ?? '').trim();

  const [recusando, setRecusando] = useState(false);
  const [motivoTipo, setMotivoTipo] = useState('');
  const [nota, setNota] = useState('');
  const [enviando, setEnviando] = useState(false);

  const decidir = (decisao: 'aprovar' | 'parquear' | 'recusar') => {
    setEnviando(true);
    router.post(
      `/forja/motor/${c.id}/decidir`,
      {
        decisao,
        motivo: decisao === 'recusar' ? nota : null,
        motivo_tipo: decisao === 'recusar' ? motivoTipo || null : null,
        preparado_hash: decisao === 'aprovar' && pronta ? m!.hash : null,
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
  const podeRecusar = motivoTipo !== '' && (!precisaNota || nota.trim().length >= 3);
  const vaiSair = pronta && m!.na_lista && envioLigado;
  const rotuloAprovar = !pronta
    ? 'Aprovar'
    : vaiSair
      ? 'Aprovar e mandar'
      : m!.na_lista
        ? 'Aprovar (envio desligado)'
        : 'Aprovar (não manda mensagem)';

  return (
    <div
      data-contract="cartao-no-titulo"
      data-situacao="cartao"
      data-testid={`motor-titulo-cartao-${c.id}`}
      className="rounded-md border border-border px-3 py-2.5 space-y-2.5"
    >
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <div className="text-[10.5px] uppercase tracking-widest text-muted-foreground font-medium">Cartão do motor</div>
          <div className="text-[13px] font-semibold text-foreground leading-snug">{c.titulo}</div>
        </div>
        {estado && (
          <Badge variant={proposta ? 'info' : (VARIANTE_ESTADO[estado.chave] ?? 'neutral')}>{estado.rotulo}</Badge>
        )}
      </div>

      {outros > 0 && (
        <p className="text-[11.5px] text-muted-foreground">
          Esta cobrança inclui mais {outros} {outros === 1 ? 'título' : 'títulos'} do mesmo cliente, {brl(c.rs_em_jogo)} no total. A
          decisão vale para a cobrança inteira.
        </p>
      )}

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
                {m.canal} para <span className="font-medium text-foreground">{m.destinatario?.nome}</span>
                {m.destinatario?.celular ? ` · ${m.destinatario.celular}` : ''}
                {m.tom && m.tom !== 'padrao' ? ` · tom ${ROTULO_TOM[m.tom]?.toLowerCase() ?? m.tom}` : ''}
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
                </div>
              )}
            </>
          ) : (
            <p className="text-[11.5px] text-muted-foreground">{m.motivo ?? 'A mensagem não ficou pronta.'}</p>
          )}
        </div>
      )}

      {erroDaqui && (
        <p role="alert" className="text-[12px] text-destructive">
          {erroDaqui}
        </p>
      )}

      {proposta && (recusando ? (
        <div data-contract="recusa" className="space-y-2 text-[12.5px]">
          <p className="text-[12px] font-medium">Por que não?</p>
          <RadioGroup value={motivoTipo} onValueChange={setMotivoTipo} aria-label="Motivo da recusa">
            {motivos.map((mo) => (
              <label key={mo.chave} htmlFor={`motor-titulo-motivo-${c.id}-${mo.chave}`} className="flex items-center gap-2">
                <RadioGroupItem id={`motor-titulo-motivo-${c.id}-${mo.chave}`} value={mo.chave} />
                {mo.rotulo}
              </label>
            ))}
          </RadioGroup>
          {motivoTipo === 'valor_errado' && (
            <p className="text-[11px] text-muted-foreground">Os títulos ficam marcados para conferir o valor.</p>
          )}
          <Textarea
            value={nota}
            onChange={(e) => setNota(e.target.value)}
            placeholder={precisaNota ? 'Conte o motivo. Ele ensina o motor.' : 'Quer contar mais? (opcional)'}
            aria-label="Detalhe da recusa"
          />
          <div className="flex gap-2">
            <Button size="sm" variant="destructive" disabled={enviando || !podeRecusar} onClick={() => decidir('recusar')}>
              Recusar
            </Button>
            <Button size="sm" variant="ghost" onClick={() => setRecusando(false)}>
              Voltar
            </Button>
          </div>
        </div>
      ) : (
        <div className="flex flex-wrap gap-2">
          <Button size="sm" disabled={enviando || (pronta && texto.trim() === '')} onClick={() => decidir('aprovar')}>
            {rotuloAprovar}
          </Button>
          <Button size="sm" variant="outline" disabled={enviando} onClick={() => decidir('parquear')}>
            Parquear
          </Button>
          <Button size="sm" variant="ghost" disabled={enviando} onClick={() => setRecusando(true)}>
            Recusar
          </Button>
        </div>
      ))}

      <Link href="/forja/motor" className="inline-block text-[11.5px] text-muted-foreground underline-offset-2 hover:underline">
        Ver todas as propostas do motor
      </Link>
    </div>
  );
}
