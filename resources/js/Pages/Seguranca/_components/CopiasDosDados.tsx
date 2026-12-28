// Cópia de todos os dados da empresa, em planilhas dentro de um zip. O administrador libera antes.
import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { useState, type FormEvent } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Switch } from '@/Components/ui/switch';
import { type Copia } from './tipos';

const SITUACAO: Record<Copia['situacao'], string> = { fazendo: 'Sendo feita', pronta: 'Pronta', vencida: 'Venceu', falhou: 'Não deu certo. Peça de novo.' };
const tamanho = (b: number | null) => (b === null ? '' : b < 1048576 ? `${Math.max(1, Math.round(b / 1024))} KB` : `${(b / 1048576).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} MB`);

export function CopiasDosDados({ ligada, copias, agir }: { ligada: boolean; copias: Copia[]; agir: (url: string, metodo: 'POST' | 'PUT', corpo: unknown, so: string[]) => Promise<void> }) {
  const [senha, setSenha] = useState('');
  const pedir = (e: FormEvent) => {
    e.preventDefault();
    void agir('/seguranca/copias', 'POST', { senha }, ['copias']);
    setSenha('');
  };

  return (
    <Stack gap={5} data-contract="copias-dos-dados">
      <Inline gap={2}>
        <Switch id="cp-ligada" checked={ligada} onCheckedChange={(on) => void agir('/seguranca/regras', 'PUT', { copia_dos_dados: on }, ['regras', 'copia_ligada', 'copias'])} />
        <Label htmlFor="cp-ligada" className="font-normal">Permitir que os administradores baixem a cópia de todos os dados</Label>
      </Inline>
      {ligada ? <Grid asChild gap={2}><form onSubmit={pedir}>
        <Label htmlFor="cp-senha">Baixar tudo da minha empresa</Label>
        <p id="cp-ajuda" className="text-sm text-muted-foreground">Clientes, produtos, vendas, financeiro e o resto, uma planilha para cada assunto. Senhas e certificados não vão. Digite a sua senha para pedir.</p>
        <Inline gap={2}>
          <Input id="cp-senha" type="password" autoComplete="current-password" aria-describedby="cp-ajuda" className="w-60" value={senha} onChange={(e) => setSenha(e.target.value)} />
          <Button type="submit" disabled={!senha}>Pedir a cópia</Button>
        </Inline>
      </form></Grid> : null}
      {copias.length ? (
        <ul className="divide-y divide-border" aria-label="Cópias pedidas">
          {copias.map((c) => (
            <Inline asChild key={c.id} wrap justify="between" gap={3} className="py-2.5 text-sm"><li>
              <span>{fmtDataHoraBr(c.quando)}<span className="text-muted-foreground"> por {c.quem || 'alguém que saiu'}</span></span>
              {c.situacao === 'pronta'
                ? <Inline gap={2}><span className="text-muted-foreground">{tamanho(c.tamanho)}, até {fmtDataHoraBr(c.vence_em)}</span><Button asChild size="sm" variant="outline"><a href={`/seguranca/copias/${c.id}`}>Baixar</a></Button></Inline>
                : <span className={c.situacao === 'falhou' ? 'text-destructive' : 'text-muted-foreground'}>{SITUACAO[c.situacao]}</span>}
            </li></Inline>
          ))}
        </ul>
      ) : ligada ? <EmptyState title="Nenhuma cópia pedida" description="A cópia pronta aparece aqui e some quando vence." /> : null}
    </Stack>
  );
}
