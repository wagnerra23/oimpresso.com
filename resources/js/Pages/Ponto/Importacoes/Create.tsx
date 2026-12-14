// @docvault
//   tela: /ponto/importacoes/create
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-010
//   rules: R-PONT-001
//   adrs: tech/0001
//   tests: Modules/PontoWr2/Tests/Feature/ImportacoesCreateTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { ArrowLeft, Info, Upload } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';

export default function ImportacoesCreate() {
  const [arrastando, setArrastando] = useState(false);
  const form = useForm({
    tipo: 'AFD',
    arquivo: null as File | null,
  });

  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (!form.data.arquivo) {
      toast.error('Selecione um arquivo.');
      return;
    }
    form.post('/ponto/importacoes', {
      forceFormData: true,
      onSuccess: () => toast.success('Arquivo enviado para processamento.'),
      onError: (e) => toast.error(Object.values(e)[0] as string),
    });
  };

  return (
    <>
      {/* PageHeader canon, modo FOCO (form: sem abas, só Voltar) — skill pageheader-canon.
          O header antigo usava uma classe sem escopo no shell do Ponto:
          o título saía sem estilo nenhum, com o tamanho do texto do corpo. */}
      <PageHeader
        title="Nova importação"
        suffix=" · AFD/AFDT"
        subtitle="Envie o arquivo AFD (Portaria MTP 671/2021) ou AFDT gerado pelo REP."
        actions={
          <Button variant="outline" size="sm" asChild>
            <a href="/ponto/importacoes"><ArrowLeft size={14} className="mr-1.5" aria-hidden /> Voltar</a>
          </Button>
        }
      />
      <div className="mx-auto max-w-2xl p-6 space-y-4">

        <Alert>
          <Info size={14} aria-hidden />
          <AlertTitle>Como funciona</AlertTitle>
          <AlertDescription className="text-xs space-y-1">
            <p>1. Exporte no relógio de ponto (REP) o arquivo AFD (Portaria MTP 671/2021) ou AFDT e envie aqui.</p>
            <p>2. O sistema confere a impressão digital do arquivo (SHA-256): o mesmo arquivo não entra duas vezes.</p>
            <p>3. As linhas são lidas em segundo plano e viram marcações que não podem ser editadas, só anuladas com registro.</p>
            <p>4. Você acompanha o andamento na tela da importação, que abre logo depois do envio.</p>
          </AlertDescription>
        </Alert>

        <Card data-contract="importacoes-upload-do-arquivo">
          <CardHeader>
            <CardTitle className="text-base">Upload do arquivo</CardTitle>
          </CardHeader>
          <CardContent>
            <form onSubmit={submit} className="space-y-4">
              <div>
                <Label htmlFor="tipo">Tipo *</Label>
                <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
                  <SelectTrigger id="tipo"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="AFD">AFD (Arquivo Fonte de Dados)</SelectItem>
                    <SelectItem value="AFDT">AFDT (Arquivo Fonte de Dados Tratados)</SelectItem>
                  </SelectContent>
                </Select>
              </div>

              <div>
                <Label htmlFor="arquivo">Arquivo .txt *</Label>
                {/* Arrastar e soltar (onda F): a área inteira aceita o arquivo; o input nativo segue
                    dentro dela para teclado e leitor de tela. Mesmo campo, mesmo envio. */}
                <div
                  role="group"
                  aria-label="Área para soltar o arquivo"
                  data-testid="arquivo-soltar"
                  onDragOver={(e) => { e.preventDefault(); setArrastando(true); }}
                  onDragLeave={() => setArrastando(false)}
                  onDrop={(e) => {
                    e.preventDefault();
                    setArrastando(false);
                    const f = e.dataTransfer.files?.[0];
                    if (f) form.setData('arquivo', f);
                  }}
                  className={`mt-1 rounded-md border border-dashed p-3 transition-colors ${arrastando ? 'border-primary bg-primary/5' : 'border-border'}`}
                >
                  <p className="mb-2 text-xs text-muted-foreground">Arraste o arquivo para cá ou escolha no computador.</p>
                  <Input
                    id="arquivo"
                    type="file"
                    accept=".txt"
                    aria-required="true"
                    aria-invalid={form.errors.arquivo ? true : undefined}
                    aria-describedby={form.errors.arquivo ? 'arquivo-erro' : undefined}
                    onChange={(e) => form.setData('arquivo', e.target.files?.[0] ?? null)}
                  />
                </div>
                {form.data.arquivo && (
                  <p className="text-xs text-muted-foreground mt-1">
                    {form.data.arquivo.name} ({(form.data.arquivo.size / 1024).toFixed(1)} KB)
                  </p>
                )}
                {/* Erro do servidor (ex.: arquivo já importado — mesmo SHA-256) fica no campo,
                    não só no toast que some em segundos. */}
                {form.errors.arquivo && (
                  <p id="arquivo-erro" role="alert" className="text-xs text-destructive mt-1">{form.errors.arquivo}</p>
                )}

                {form.progress && (
                  <div className="mt-2">
                    <div
                      role="progressbar"
                      aria-label="Envio do arquivo"
                      aria-valuemin={0}
                      aria-valuemax={100}
                      aria-valuenow={form.progress.percentage ?? 0}
                      className="h-1.5 bg-muted rounded-full overflow-hidden"
                    >
                      <div className="h-full bg-primary transition-all" style={{ width: `${form.progress.percentage}%` }} />
                    </div>
                    <p className="text-xs text-muted-foreground mt-1">
                      Enviando {form.progress.percentage}%
                    </p>
                  </div>
                )}
              </div>

              {!form.data.arquivo && !form.processing && (
                <p id="enviar-motivo" className="text-right text-xs text-muted-foreground">
                  Escolha o arquivo para liberar o envio.
                </p>
              )}
              <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" asChild>
                  <a href="/ponto/importacoes">Cancelar</a>
                </Button>
                <Button
                  type="submit"
                  disabled={form.processing || !form.data.arquivo}
                  aria-describedby={!form.data.arquivo ? 'enviar-motivo' : undefined}
                  className="gap-1.5"
                >
                  <Upload size={14} aria-hidden />
                  {form.processing ? 'Enviando…' : 'Enviar e processar'}
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      </div>
    </>
  );
}

ImportacoesCreate.layout = (page: ReactNode) => (
  <AppShellV2 title="Nova importação" breadcrumbItems={[
    { label: 'Ponto WR2' },
    { label: 'Importações', href: '/ponto/importacoes' },
    { label: 'Nova' },
  ]}>
    {page}
  </AppShellV2>
);
