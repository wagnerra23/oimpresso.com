// Cartão da tela do celular: o essencial de uma proposta do motor, com botões grandes.
// Mostra a mensagem exata (quando a ação fala com o cliente) porque o dono aprova pelo texto
// que viu: Aprovar manda o hash dessa mensagem (e o texto dele, se editou). Cabe em 375 px:
// nada de tabela, tudo em uma coluna. Os tipos e ajudas são os mesmos da tela do computador.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Textarea } from '@/Components/ui/textarea';
import CodigoNoWhatsapp from './CodigoNoWhatsapp';
import MotivoDoNao from './MotivoDoNao';
import { nomeLegivel } from '@/Lib/nome-legivel';
import TopoDoCartao from './TopoDoCartao';
import type { Cartao, MotivoRecusa } from './tipos';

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
  // Onda D: proposta interna (preço, lista de ligação), só para ler; aprovar guarda o rascunho.
  const rascunho = m?.status === 'rascunho' && !!m.texto && !!m.hash;
  const editada = pronta && texto.trim() !== (m?.texto ?? '').trim();
  // Mais de uma pessoa possível: a escolha é na conversa ou no computador; antes dela, aprovar é recusado.
  const escolhendo = m?.status === 'escolher_destinatario';
  const [editando, setEditando] = useState(false);
  const [recusando, setRecusando] = useState(false);
  const [enviando, setEnviando] = useState(false);
  // Recado a pessoa: vale a chave do tipo da pessoa, não a do cliente.
  const vaiSair = pronta && !!m!.na_lista && (m!.para ? m!.envio_ligado === true : envioLigado);

  const decidir = (decisao: 'aprovar' | 'parquear' | 'recusar', motivoTipo: string | null = null, nota = '') => {
    setEnviando(true);
    router.post(
      `/forja/motor/celular/${c.id}/decidir`,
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

  return (
    <article
      data-contract="cartao-celular"
      data-testid={`motor-celular-${c.id}`}
      className="space-y-3 rounded-[12px] border border-border bg-card p-4 text-base"
    >
      <TopoDoCartao c={c} nivel="h2" />

      {m && (
        <div data-contract="mensagem-exata" className="space-y-2 rounded-[8px] border border-border p-3">
          {pronta ? (
            <>
              <p className="text-sm text-muted-foreground">
                {m.canal} para <span className="font-medium text-foreground">{nomeLegivel(m.destinatario?.nome ?? '')}</span>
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
              {!m.na_lista ? (
                <p className="text-sm text-muted-foreground">Esta ação ainda não manda mensagem ao cliente.</p>
              ) : (
                m.para && !vaiSair && <p className="text-sm text-muted-foreground">O envio a esta pessoa está desligado: nada sai.</p>
              )}
            </>
          ) : rascunho ? (
            <>
              <p className="text-sm text-muted-foreground">Rascunho interno: nada sai da empresa. Quem aplica é você.</p>
              <p className="whitespace-pre-line text-base">{m.texto}</p>
            </>
          ) : (
            <p className="text-sm text-muted-foreground">{escolhendo ? 'Há mais de uma pessoa com esse nome. Escolha quem recebe na tela do computador.' : (m.motivo ?? 'A mensagem não ficou pronta.')}</p>
          )}
        </div>
      )}

      <CodigoNoWhatsapp codigo={c.codigo} celular />

      {erroDaqui && (
        <p role="alert" className="text-sm text-destructive">
          {erroDaqui}
        </p>
      )}

      {recusando ? (
        <div data-contract="recusa">
          <MotivoDoNao
            c={c}
            motivos={motivos}
            enviando={enviando}
            celular
            onRecusar={(tipo, nota) => decidir('recusar', tipo, nota)}
            onVoltar={() => setRecusando(false)}
          />
        </div>
      ) : (
        <div className="space-y-2">
          <Button
            className="h-14 w-full text-base"
            disabled={enviando || escolhendo || (pronta && texto.trim() === '')}
            onClick={() => decidir('aprovar')}
          >
            {vaiSair ? 'Aprovar e mandar' : rascunho ? 'Aprovar e guardar' : 'Aprovar'}
          </Button>
          <div className={pronta ? 'grid grid-cols-3 gap-2' : 'grid grid-cols-2 gap-2'}>
            {pronta && (
              <Button variant="outline" className="h-12 text-base" onClick={() => setEditando((e) => !e)}>
                {editando ? 'Pronto' : 'Editar'}
              </Button>
            )}
            <Button variant="outline" className="h-12 text-base" disabled={enviando} onClick={() => decidir('parquear')}>
              Depois
            </Button>
            <Button variant="ghost" className="h-12 text-base" disabled={enviando} onClick={() => setRecusando(true)}>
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
