// @docvault
//   tela: /ponto/configuracoes/reps
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-005
//   rules: R-PONT-001, R-PONT-006
//   tests: Modules/PontoWr2/Tests/Feature/ConfiguracoesRepsTest

import AppShellV2 from '@/Layouts/AppShellV2';
import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import { Inline } from '@/Components/layout';
import { Link, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { ArrowLeft, Plus } from 'lucide-react';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';

interface Rep {
  id: number;
  tipo: string;
  identificador: string;
  descricao: string | null;
  local: string | null;
  cnpj: string | null;
  ativo: boolean;
}

interface Props {
  reps: {
    data: Rep[];
    total: number;
    current_page: number;
    last_page: number;
  };
}

export default function ReposIndex({ reps }: Props) {
  const form = useForm({
    tipo: 'REP_P',
    identificador: '',
    descricao: '',
    local: '',
    cnpj: '',
  });

  const identificadorFaltam = Math.max(0, 17 - form.data.identificador.length);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    form.post('/ponto/configuracoes/reps', {
      // Limpa só no sucesso: antes o reset rodava no onFinish e apagava o que o usuário
      // digitou também quando o servidor recusava.
      onSuccess: () => { toast.success('REP cadastrado.'); form.reset(); },
      onError: () => toast.error('Verifique os campos destacados.'),
    });
  };

  return (
    <>
      <div className="mx-auto max-w-5xl p-6 space-y-4">
        {/* ADR 0182 PageHeader canon — Wave Ponto 2026-05-22 */}
        <PontoAreaHeader active="configuracoes" />
        <Inline justify="between" align="center" gap={3}>
          <div>
            <h2 className="text-lg font-semibold">REPs <span className="text-muted-foreground font-normal">· Registradores Eletrônicos</span></h2>
            <p className="text-sm text-muted-foreground">Dispositivos REP-P/C/A conforme Portaria MTP 671/2021. Identificador de 17 caracteres.</p>
          </div>
          <Inline gap={2} align="center">
            <Button variant="outline" size="sm" asChild>
              <Link href="/ponto/configuracoes"><ArrowLeft size={14} className="mr-1.5" aria-hidden /> Configurações</Link>
            </Button>
          </Inline>
        </Inline>

        <div className="grid grid-cols-1 md:grid-cols-5 gap-4">
          {/* Form de cadastro — coluna 2 (menor) */}
          <Card className="md:col-span-2" data-contract="configuracoes-cadastrar-novo-rep">
            <CardHeader>
              <CardTitle className="text-base flex items-center gap-2">
                <Plus size={16} /> Cadastrar REP
              </CardTitle>
              <CardDescription className="text-xs">
                Identificador = CNPJ (14) + sequencial (3) conforme Anexo I da Portaria.
              </CardDescription>
            </CardHeader>
            <CardContent>
              <form onSubmit={submit} className="space-y-3">
                <div>
                  <Label htmlFor="tipo">Tipo *</Label>
                  <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
                    <SelectTrigger id="tipo"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      <SelectItem value="REP_P">REP-P (Programa)</SelectItem>
                      <SelectItem value="REP_C">REP-C (Convencional)</SelectItem>
                      <SelectItem value="REP_A">REP-A (Alternativo)</SelectItem>
                    </SelectContent>
                  </Select>
                </div>
                <div>
                  <Label htmlFor="identificador">Identificador (17 caracteres) *</Label>
                  <Input id="identificador" value={form.data.identificador}
                         onChange={(e) => form.setData('identificador', e.target.value.toUpperCase())}
                         maxLength={17} minLength={17}
                         placeholder="12345678000100001"
                         aria-required="true"
                         aria-invalid={form.errors.identificador ? true : undefined}
                         aria-describedby="identificador-ajuda"
                         className="font-mono" />
                  {/* Contador ao vivo: o usuário vê quanto falta ANTES de enviar (o servidor
                      segue sendo quem valida o formato). */}
                  <p id="identificador-ajuda" className={`text-xs mt-1 ${form.errors.identificador ? 'text-destructive' : 'text-muted-foreground'}`}>
                    {form.errors.identificador
                      ?? (identificadorFaltam > 0
                        ? `${form.data.identificador.length}/17 · faltam ${identificadorFaltam}`
                        : '17/17 · completo')}
                  </p>
                </div>
                <div>
                  <Label htmlFor="descricao">Descrição *</Label>
                  <Input id="descricao" value={form.data.descricao}
                         aria-required="true"
                         onChange={(e) => form.setData('descricao', e.target.value)} maxLength={120} />
                  {form.errors.descricao && <p role="alert" className="text-xs text-destructive mt-1">{form.errors.descricao}</p>}
                </div>
                <div>
                  <Label htmlFor="local">Local</Label>
                  <Input id="local" value={form.data.local}
                         onChange={(e) => form.setData('local', e.target.value)} maxLength={120} />
                </div>
                <div>
                  <Label htmlFor="cnpj">CNPJ</Label>
                  <Input id="cnpj" value={form.data.cnpj}
                         onChange={(e) => form.setData('cnpj', e.target.value.replace(/\D/g, ''))}
                         maxLength={14} className="font-mono" />
                </div>
                <Button type="submit" disabled={form.processing || identificadorFaltam > 0} className="w-full">
                  {form.processing ? 'Cadastrando…' : 'Cadastrar REP'}
                </Button>
                {identificadorFaltam > 0 && (
                  <p className="text-xs text-muted-foreground">Complete os 17 caracteres do identificador para cadastrar.</p>
                )}
              </form>
            </CardContent>
          </Card>

          {/* Lista — coluna 3 (maior) */}
          <Card className="md:col-span-3" data-contract="configuracoes-reps-cadastrados">
            <CardHeader>
              <CardTitle className="text-base">REPs cadastrados</CardTitle>
              <CardDescription className="text-xs">
                {reps.total === 1 ? '1 dispositivo' : `${reps.total} dispositivos`}
              </CardDescription>
            </CardHeader>
            <CardContent className="p-0">
              {reps.data.length === 0 ? (
                <EmptyState
                  icon="clock"
                  title="Nenhum REP cadastrado ainda."
                  description="Cadastre ao lado o primeiro registrador para importar os arquivos AFD dele."
                  className="py-10"
                />
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-xs">
                    <thead className="border-b border-border bg-muted/30 text-muted-foreground">
                      <tr>
                        <th scope="col" className="text-left p-2 font-medium">Tipo</th>
                        <th scope="col" className="text-left p-2 font-medium">Identificador</th>
                        <th scope="col" className="text-left p-2 font-medium">Descrição</th>
                        <th scope="col" className="text-left p-2 font-medium">Local</th>
                        <th scope="col" className="text-center p-2 font-medium">Ativo</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {reps.data.map((r) => (
                        <tr key={r.id} className="hover:bg-accent/30">
                          <td className="p-2">
                            <Badge variant="outline" className="text-[10px]">{r.tipo}</Badge>
                          </td>
                          <td className="p-2 font-mono">{r.identificador}</td>
                          <td className="p-2">{r.descricao ?? '—'}</td>
                          <td className="p-2 text-muted-foreground">{r.local ?? '—'}</td>
                          <td className="p-2 text-center">
                            {r.ativo ? <Badge className="text-[10px]">Ativo</Badge> : <span className="text-muted-foreground">—</span>}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </CardContent>
          </Card>
        </div>
      </div>
    </>
  );
}

ReposIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="REPs · Ponto" breadcrumbItems={[
    { label: 'Ponto WR2' },
    { label: 'Configurações', href: '/ponto/configuracoes' },
    { label: 'REPs' },
  ]}>
    {page}
  </AppShellV2>
);
