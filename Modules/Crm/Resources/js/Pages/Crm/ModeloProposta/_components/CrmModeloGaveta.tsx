// Gaveta "Editar modelo" (onda F-backend, UC-CRMMOD-07). Lê de GET /crm/proposal-template/dados e grava
// por PATCH na mesma rota. O corpo é texto: linha em branco separa parágrafos, e nada do que se digita
// vira formatação (o servidor escapa). Anexos e formatação rica seguem no editor completo.

import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Skeleton } from '@/Components/ui/skeleton';
import { Stack } from '@/Components/layout';
import { CrmGaveta, CrmSecao } from '../../_components/CrmBlocos';
import { crmJson } from '../../_components/crmJson';

interface Dados { assunto: string; cc: string | null; bcc: string | null; corpo: string }
type Campo = keyof Dados;

const CAMPOS: { campo: Exclude<Campo, 'corpo'>; rotulo: string }[] = [
  { campo: 'assunto', rotulo: 'Assunto' },
  { campo: 'cc', rotulo: 'Cópia' },
  { campo: 'bcc', rotulo: 'Cópia oculta' },
];

export default function CrmModeloGaveta({ editorCompleto, onFechar, onSalvo }: {
  editorCompleto: string; onFechar: () => void; onSalvo: (msg: string) => void;
}) {
  const [dados, setDados] = useState<Dados | null>(null);
  const [falhou, setFalhou] = useState<string | null>(null);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [salvando, setSalvando] = useState(false);

  useEffect(() => {
    let vivo = true;
    crmJson<Dados>('/crm/proposal-template/dados').then((r) => {
      if (!vivo) return;
      if (r.ok && r.dados) setDados(r.dados);
      else setFalhou(r.msg ?? 'Não foi possível abrir o modelo.');
    });
    return () => { vivo = false; };
  }, []);

  const muda = (campo: Campo, valor: string) => setDados((d) => (d ? { ...d, [campo]: valor } : d));

  async function salvar() {
    if (!dados) return;
    setSalvando(true);
    const r = await crmJson('/crm/proposal-template/dados', 'PATCH', { ...dados, cc: dados.cc || null, bcc: dados.bcc || null });
    setSalvando(false);
    if (r.ok) { onSalvo(r.msg ?? 'Modelo de proposta salvo.'); return; }
    setErros(Object.keys(r.erros).length ? r.erros : { geral: r.msg ?? 'Não foi possível salvar. Tente de novo.' });
  }

  const ligar = (campo: string) => (erros[campo] ? { 'aria-invalid': true as const, 'aria-describedby': `modelo-${campo}-erro` } : {});
  const erroDe = (campo: string) => erros[campo]
    ? <p id={`modelo-${campo}-erro`} role="alert" className="text-xs text-destructive">{erros[campo]}</p>
    : null;

  return (
    <CrmGaveta
      data-contract="crm-modelo-gaveta"
      titulo="Editar modelo de proposta"
      subtitulo="Vale para toda proposta enviada a partir de agora. Anexos e formatação ficam no editor completo."
      onFechar={onFechar}
      rodape={dados ? (
        <>
          <Button variant="outline" asChild><a href={editorCompleto}>Editor completo</a></Button>
          <Button variant="outline" onClick={onFechar}>Cancelar</Button>
          <Button onClick={salvar} disabled={salvando}>{salvando ? 'Salvando…' : 'Salvar modelo'}</Button>
        </>
      ) : null}
    >
      {falhou ? <p role="alert" className="px-[18px] text-sm text-destructive">{falhou}</p> : null}
      {!dados && !falhou ? <Stack gap={2} className="px-[18px]"><Skeleton className="h-8 w-full" /><Skeleton className="h-32 w-full" /></Stack> : null}
      {dados ? (
        <CrmSecao titulo="Modelo">
          <Stack gap={3}>
            {CAMPOS.map(({ campo, rotulo }) => (
              <Stack key={campo} gap={1}>
                <Label htmlFor={`modelo-${campo}`}>{rotulo}</Label>
                <Input id={`modelo-${campo}`} value={dados[campo] ?? ''} {...ligar(campo)} onChange={(e) => muda(campo, e.target.value)} />
                {erroDe(campo)}
              </Stack>
            ))}
            <Stack gap={1}>
              <Label htmlFor="modelo-corpo">Corpo da proposta</Label>
              <Textarea id="modelo-corpo" rows={10} value={dados.corpo} {...ligar('corpo')} onChange={(e) => muda('corpo', e.target.value)} />
              <p className="text-xs text-muted-foreground">Deixe uma linha em branco para separar parágrafos.</p>
              {erroDe('corpo')}
            </Stack>
            {erros.geral ? <p role="alert" className="text-sm text-destructive">{erros.geral}</p> : null}
          </Stack>
        </CrmSecao>
      ) : null}
    </CrmGaveta>
  );
}
