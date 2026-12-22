// O que se faz com o chamado aberto: virar tarefa na Forja, fechar com motivo, reabrir ([W] 2026-12-22).
// Quem decide o que cada situação aceita é o servidor (TriarChamado); aqui só se mostra o botão que cabe.

import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';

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
  /** Código da tarefa ligada na Forja. */
  tarefa: string | null;
  /** Superadmin: a tarefa entra direto na fila; a dos outros espera aprovação. */
  decideDireto: boolean;
}

export default function AcoesDoChamado({ id, status, tarefa, decideDireto }: Props) {
  const [aberto, setAberto] = useState<'tarefa' | 'fechar' | null>(null);
  const [titulo, setTitulo] = useState('');
  const [motivo, setMotivo] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);

  const abrir = (qual: 'tarefa' | 'fechar') => {
    setTitulo('');
    setMotivo('');
    setErro(null);
    setAberto(qual);
  };

  const enviar = (acao: 'tarefa' | 'fechar' | 'reabrir', dados: Record<string, string>) =>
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
    if (aberto === 'tarefa') enviar('tarefa', { titulo });
    if (aberto === 'fechar') enviar('fechar', { motivo });
  };

  return (
    <div data-contract="triagem">
      <Inline gap={2} wrap>
        {status === 'pending' && <Button size="sm" onClick={() => abrir('tarefa')}>Virar tarefa</Button>}
        {status !== 'closed' && <Button size="sm" variant="outline" onClick={() => abrir('fechar')}>Fechar</Button>}
        {status === 'closed' && (
          <Button size="sm" variant="outline" disabled={enviando} onClick={() => enviar('reabrir', {})}>Reabrir</Button>
        )}
      </Inline>

      <Dialog open={aberto !== null} onOpenChange={(v) => !v && !enviando && setAberto(null)}>
        <DialogContent>
          <form onSubmit={confirmar} className="space-y-4">
            <DialogHeader>
              <DialogTitle>{aberto === 'tarefa' ? `Virar tarefa · chamado ${id}` : `Fechar o chamado ${id}`}</DialogTitle>
              <DialogDescription>
                {aberto === 'tarefa'
                  ? decideDireto
                    ? 'A tarefa entra na fila da Forja, ligada a este chamado.'
                    : 'A tarefa vai para a mesa de Aprovações da Forja. Se for recusada, o chamado volta com o motivo.'
                  : tarefa
                    ? `A tarefa ${tarefa} continua na Forja. Quem abriu o chamado não é avisado.`
                    : 'Quem abriu o chamado não é avisado. Dá para reabrir depois.'}
              </DialogDescription>
            </DialogHeader>

            {aberto === 'tarefa' ? (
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
                  Toda a equipe vê a tarefa: não escreva nome nem dado do cliente. O relato fica só aqui.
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
              <Button type="submit" disabled={enviando || (aberto === 'tarefa' ? titulo.trim() === '' : motivo === '')}>
                {aberto === 'tarefa' ? 'Criar tarefa' : 'Fechar chamado'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
