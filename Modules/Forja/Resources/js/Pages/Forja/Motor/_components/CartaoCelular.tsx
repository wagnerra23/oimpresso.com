// Cartão da tela do celular: o essencial de uma proposta do motor, com botões grandes.
// Mostra a mensagem exata (quando a ação fala com o cliente) porque o dono aprova pelo texto
// que viu: Aprovar manda o hash dessa mensagem (e o texto dele, se editou). Cabe em 375 px:
// nada de tabela, tudo em uma coluna. Os tipos e ajudas são os mesmos da tela do computador.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Textarea } from '@/Components/ui/textarea';
import { brl, type Cartao, type MotivoRecusa } from './tipos';

type Props = {
  c: Cartao;
  envioLigado: boolean;
  motivos: MotivoRecusa[];
  // Texto da mensagem que está na tela agora (o do sistema ou o editado pelo dono).
  texto: string;
  onTexto: (id: number, texto: string) => void;
};

export default function CartaoCelular({ c, envioLigado, motivos, texto, onTexto }: Props) {
  const erros = (usePage().props as { errors?: Record<string, string> }).errors ?? {};
  const erroDaqui = erros.tarefa === String(c.id) ? erros.decisao : null;

  const m = c.mensagem;
  const pronta = m?.status === 'pronto' && !!m.texto && !!m.hash;
  const editada = pronta && texto.trim() !== (m?.texto ?? '').trim();
  const [editando, setEditando] = useState(false);
  const [recusando, setRecusando] = useState(false);
  const [motivoTipo, setMotivoTipo] = useState('');
  const [nota, setNota] = useState('');
  const [enviando, setEnviando] = useState(false);

  const precisaNota = motivoTipo === '' || motivoTipo === 'outro';
  const podeRecusar = motivoTipo !== '' && (!precisaNota || nota.trim().length >= 3);
  const vaiSair = pronta && !!m!.na_lista && envioLigado;

  const decidir = (decisao: 'aprovar' | 'recusar') => {
    setEnviando(true);
    router.post(
      `/forja/motor/celular/${c.id}/decidir`,
      {
        decisao,
        motivo: decisao === 'recusar' ? nota : null,
        motivo_tipo: decisao === 'recusar' ? motivoTipo || null : null,
        preparado_hash: decisao === 'aprovar' && pronta ? m!.hash : null,
        mensagem: decisao === 'aprovar' && editada ? texto : null,
      },
      { preserveScroll: true, onFinish: () => setEnviando(false) },
    );
  };

  return (
    <article
      data-contract="cartao-celular"
      data-testid={`motor-celular-${c.id}`}
      className="space-y-3 rounded-xl border border-border bg-card p-4 text-base shadow-sm"
    >
      <header className="space-y-1">
        <h2 className="text-base font-semibold leading-snug">{c.titulo}</h2>
        <p className="text-sm text-muted-foreground">
          {brl(c.rs_em_jogo)} em jogo
          {c.detalhe.maior_atraso_dias != null ? `, ${c.detalhe.maior_atraso_dias} dias de atraso` : ''}
        </p>
      </header>

      {m && (
        <div data-contract="mensagem-exata" className="space-y-2 rounded-lg bg-muted p-3">
          {pronta ? (
            <>
              <p className="text-sm text-muted-foreground">
                {m.canal} para <span className="font-medium text-foreground">{m.destinatario?.nome}</span>
                {m.destinatario?.celular ? `, ${m.destinatario.celular}` : ''}
              </p>
              {editando ? (
                <>
                  <Textarea
                    value={texto}
                    maxLength={m.limite ?? 1000}
                    rows={7}
                    className="text-base"
                    onChange={(e) => onTexto(c.id, e.target.value)}
                    aria-label="Texto da mensagem"
                  />
                  <p className="text-sm text-muted-foreground">
                    O valor e o destinatário vêm do sistema e não mudam.
                    {m.marca_link ? ` Mantenha ${m.marca_link}: ele vira o link de pagamento.` : ''}
                  </p>
                </>
              ) : (
                <p className="whitespace-pre-line text-base">{texto}</p>
              )}
              {editada && <p className="text-sm font-medium">Você mudou o texto. É este texto que vai ser aprovado.</p>}
              {!m.na_lista && <p className="text-sm text-muted-foreground">Esta ação ainda não manda mensagem ao cliente.</p>}
            </>
          ) : (
            <p className="text-sm text-muted-foreground">{m.motivo ?? 'A mensagem não ficou pronta.'}</p>
          )}
        </div>
      )}

      {erroDaqui && (
        <p role="alert" className="text-sm text-destructive">
          {erroDaqui}
        </p>
      )}

      {recusando ? (
        <div data-contract="recusa" className="space-y-3">
          <p className="text-sm font-medium">Por que não?</p>
          <RadioGroup value={motivoTipo} onValueChange={setMotivoTipo} aria-label="Motivo da recusa" className="gap-1">
            {motivos.map((mo) => (
              <label
                key={mo.chave}
                htmlFor={`celular-motivo-${c.id}-${mo.chave}`}
                className="flex min-h-11 items-center gap-3 rounded-md px-2"
              >
                <RadioGroupItem id={`celular-motivo-${c.id}-${mo.chave}`} value={mo.chave} />
                {mo.rotulo}
              </label>
            ))}
          </RadioGroup>
          <Textarea
            value={nota}
            onChange={(e) => setNota(e.target.value)}
            className="text-base"
            placeholder={precisaNota ? 'Conte o motivo. Ele ensina o motor.' : 'Quer contar mais? É opcional.'}
            aria-label="Detalhe da recusa"
          />
          <div className="grid grid-cols-2 gap-2">
            <Button variant="ghost" className="h-12 text-base" onClick={() => setRecusando(false)}>
              Voltar
            </Button>
            <Button
              variant="destructive"
              className="h-12 text-base"
              disabled={enviando || !podeRecusar}
              onClick={() => decidir('recusar')}
            >
              Recusar
            </Button>
          </div>
        </div>
      ) : (
        <div className="space-y-2">
          <Button
            className="h-14 w-full text-base"
            disabled={enviando || (pronta && texto.trim() === '')}
            onClick={() => decidir('aprovar')}
          >
            {vaiSair ? 'Aprovar e mandar' : 'Aprovar'}
          </Button>
          <div className={pronta ? 'grid grid-cols-2 gap-2' : 'grid grid-cols-1 gap-2'}>
            {pronta && (
              <Button variant="outline" className="h-12 text-base" onClick={() => setEditando((e) => !e)}>
                {editando ? 'Pronto' : 'Editar texto'}
              </Button>
            )}
            <Button variant="outline" className="h-12 text-base" disabled={enviando} onClick={() => setRecusando(true)}>
              Recusar
            </Button>
          </div>
          {editada && !editando && (
            <Button variant="ghost" className="h-11 w-full text-sm" onClick={() => onTexto(c.id, m?.texto ?? '')}>
              Voltar ao texto do sistema
            </Button>
          )}
        </div>
      )}
    </article>
  );
}
