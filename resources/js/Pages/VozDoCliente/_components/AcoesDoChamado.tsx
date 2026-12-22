// O que se faz com o chamado aberto: aceitar, fechar com motivo, reabrir ([W] 2026-12-22, ADR 0507).
// Quem decide o que cada situação aceita é o servidor (TriarChamado); aqui só se mostra o botão que cabe.

import { useState, type FormEvent } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { temAba } from '@/Lib/abas-chamados';

export type Situacao = 'pending' | 'triaged' | 'closed';

/** Espelha TriarChamado::MOTIVOS. */
const MOTIVOS = [
  { id: 'resolvido', label: 'Resolvido' },
  { id: 'duplicado', label: 'Duplicado' },
  { id: 'nao_vamos_fazer', label: 'Não vamos fazer' },
];

interface Props {
  id: number;
  status: Situacao;
  /** Código do trabalho deste chamado (CHAM-<número>). */
  tarefa: string | null;
  esperaAprovacao: boolean;
  /** Superadmin: vai direto para Em andamento; o dos outros espera em Aprovar. */
  decideDireto: boolean;
}

export default function AcoesDoChamado({ id, status, tarefa, esperaAprovacao, decideDireto }: Props) {
  const veTrabalho = temAba(usePage().props, 'andamento');
  const [aberto, setAberto] = useState<'aceitar' | 'fechar' | null>(null);
  const [titulo, setTitulo] = useState('');
  const [motivo, setMotivo] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);

  const abrir = (qual: 'aceitar' | 'fechar') => {
    setTitulo('');
    setMotivo('');
    setErro(null);
    setAberto(qual);
  };

  const enviar = (acao: 'aceitar' | 'fechar' | 'reabrir', dados: Record<string, string>) =>
    router.post(`/voz-do-cliente/${id}/${acao}`, dados, {
      // `shell` traz o número ao lado do item no menu.
      only: ['sinais', 'contagem', 'mais_antigo', 'flash', 'shell'],
      preserveScroll: true,
      preserveState: true,
      onStart: () => setEnviando(true),
      onFinish: () => setEnviando(false),
      onSuccess: () => setAberto(null),
      onError: (erros) => setErro(Object.values(erros)[0] ?? 'Não foi possível salvar. Tente de novo.'),
    });

  const confirmar = (e: FormEvent) => {
    e.preventDefault();
    if (aberto === 'aceitar') enviar('aceitar', { titulo });
    if (aberto === 'fechar') enviar('fechar', { motivo });
  };

  return (
    <div data-contract="triagem">
      <Inline gap={2} wrap>
        {status === 'pending' && <Button size="sm" onClick={() => abrir('aceitar')}>Aceitar</Button>}
        {status === 'pending' && <Button size="sm" variant="outline" onClick={() => abrir('fechar')}>Fechar</Button>}
        {status === 'triaged' && tarefa && veTrabalho && (
          <Button asChild size="sm" variant="outline">
            <Link href={esperaAprovacao ? '/forja/aprovacoes' : `/forja/trabalho?q=${encodeURIComponent(tarefa)}`}>
              {esperaAprovacao ? 'Ver em Aprovar' : 'Ver em andamento'}
            </Link>
          </Button>
        )}
        {status === 'closed' && (
          <Button size="sm" variant="outline" disabled={enviando} onClick={() => enviar('reabrir', {})}>Reabrir</Button>
        )}
      </Inline>

      <Dialog open={aberto !== null} onOpenChange={(v) => !v && !enviando && setAberto(null)}>
        <DialogContent>
          <form onSubmit={confirmar} className="space-y-4">
            <DialogHeader>
              <DialogTitle>{aberto === 'aceitar' ? `Aceitar o chamado ${id}` : `Fechar o chamado ${id}`}</DialogTitle>
              <DialogDescription>
                {aberto === 'aceitar'
                  ? decideDireto
                    ? 'Vai para Em andamento, com o mesmo número.'
                    : 'Vai para Aprovar, com o mesmo número. Se for recusado, volta para a Entrada com o motivo.'
                  : 'Quem abriu o chamado não é avisado. Dá para reabrir depois.'}
              </DialogDescription>
            </DialogHeader>

            {aberto === 'aceitar' ? (
              <div className="space-y-2">
                <Label htmlFor="chamado-titulo">O que precisa ser feito</Label>
                <Input
                  id="chamado-titulo"
                  value={titulo}
                  maxLength={200}
                  aria-invalid={erro !== null}
                  aria-describedby="chamado-titulo-ajuda"
                  onChange={(e) => setTitulo(e.target.value)}
                />
                <p id="chamado-titulo-ajuda" className="text-xs text-muted-foreground">
                  Toda a equipe vê este título: não escreva nome nem dado do cliente. O relato fica só aqui.
                </p>
              </div>
            ) : (
              <RadioGroup value={motivo} onValueChange={setMotivo} aria-label="Motivo">
                {MOTIVOS.map((m) => (
                  <Inline key={m.id} gap={2} align="center">
                    <RadioGroupItem id={`motivo-${m.id}`} value={m.id} />
                    <Label htmlFor={`motivo-${m.id}`}>{m.label}</Label>
                  </Inline>
                ))}
              </RadioGroup>
            )}

            {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}

            <DialogFooter>
              <Button type="button" variant="outline" disabled={enviando} onClick={() => setAberto(null)}>Cancelar</Button>
              <Button type="submit" disabled={enviando || (aberto === 'aceitar' ? titulo.trim() === '' : motivo === '')}>
                {aberto === 'aceitar' ? 'Aceitar chamado' : 'Fechar chamado'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
