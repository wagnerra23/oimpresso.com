// Formulário único de Tarefa (Nova e Editar). Os dois arquivos repetiam os mesmos campos; aqui
// ficam o cabeçalho canon em modo FOCO, o seletor de atribuídos com busca, a checagem de datas,
// Ctrl+S e o aviso ao sair sem salvar. O envio (POST ou PUT) e a rota seguem na tela.
//
// Horas estimadas continuam texto livre (o servidor aceita até 32 caracteres e há registros
// antigos como "2h30"); o campo só abre o teclado numérico e explica o formato.

import { Link } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, ClipboardList, Save } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { FieldError, RequiredMark } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import SeletorUsuarios, { type OpcaoUsuario } from './SeletorUsuarios';
import { rotuloAtalhoSalvar, useAtalhoSalvar, useAvisoAlteracoes } from './formulario';

export interface OpcaoTodo { value: string; label: string }

export interface CamposTodo {
  task: string;
  users: number[];
  priority: string;
  status: string;
  date: string;
  end_date: string;
  estimated_hours: string;
  description: string;
  os_tipo: string | null;
  os_id: number | null;
}

interface FormTodo {
  data: CamposTodo;
  errors: Partial<Record<string, string>>;
  processing: boolean;
  isDirty: boolean;
  setData: <K extends keyof CamposTodo>(k: K, v: CamposTodo[K]) => void;
}

interface Props {
  form: FormTodo;
  titulo: string;
  subtitulo?: ReactNode;
  voltarHref: string;
  usuarios: OpcaoUsuario[];
  podeAtribuir: boolean;
  statuses: OpcaoTodo[];
  prioridades: OpcaoTodo[];
  /** Campo da OS. Vem da página, que é dona da carga adiada das OS. */
  campoOs?: ReactNode;
  autoFocus?: boolean;
  textoSalvar: string;
  enviar: () => void;
}

export default function TodoFormulario({
  form, titulo, subtitulo, voltarHref, usuarios, podeAtribuir, statuses, prioridades, campoOs, autoFocus, textoSalvar, enviar,
}: Props) {
  useAvisoAlteracoes(form.isDirty);
  const atalho = rotuloAtalhoSalvar();
  const d = form.data;
  const faltaTarefa = !d.task.trim();
  const faltaInicio = !d.date;
  const terminoAntes = !!d.end_date && !!d.date && d.end_date < d.date;
  const bloqueado = faltaTarefa || faltaInicio;
  const motivoBloqueio = faltaTarefa ? 'Escreva o que precisa ser feito para salvar.' : faltaInicio ? 'Informe a data de início para salvar.' : '';

  const salvar = () => {
    if (form.processing) return;
    if (bloqueado) {
      document.getElementById(faltaTarefa ? 'todo-task' : 'todo-date')?.focus();
      return;
    }
    enviar();
  };
  useAtalhoSalvar(salvar);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    salvar();
  };

  return (
    <>
      <PageHeader
        leading={<ClipboardList size={18} aria-hidden />}
        title={titulo}
        subtitle={subtitulo}
        actions={
          <Button variant="outline" size="sm" asChild>
            <Link href={voltarHref}>
              <ArrowLeft size={14} aria-hidden /> Voltar
            </Link>
          </Button>
        }
      />

      <Card className="mx-auto w-full max-w-3xl">
        <CardContent className="pt-6">
          <form onSubmit={submit} noValidate>
            <Stack gap={4}>
              <Stack gap={1}>
                <Label htmlFor="todo-task">
                  Tarefa <RequiredMark />
                </Label>
                <Input
                  id="todo-task"
                  value={d.task}
                  onChange={(e) => form.setData('task', e.target.value)}
                  placeholder="Ex: Enviar relatório mensal ao financeiro"
                  required
                  aria-required
                  autoFocus={autoFocus}
                  aria-invalid={form.errors.task ? true : undefined}
                  aria-describedby="todo-task-erro"
                />
                <FieldError id="todo-task-erro">{form.errors.task}</FieldError>
              </Stack>

              {campoOs}

              {podeAtribuir && usuarios.length > 0 && (
                <SeletorUsuarios
                  rotulo="Atribuir a"
                  usuarios={usuarios}
                  selecionados={d.users}
                  onChange={(ids) => form.setData('users', ids)}
                  vazio="Ninguém marcado: a tarefa fica atribuída a você."
                  erro={form.errors.users}
                />
              )}

              <Grid cols={1} gap={4} className="md:grid-cols-2">
                <Stack gap={1}>
                  <Label htmlFor="todo-priority">Prioridade</Label>
                  <Select value={d.priority} onValueChange={(v) => form.setData('priority', v)}>
                    <SelectTrigger id="todo-priority">
                      <SelectValue placeholder="Sem prioridade" />
                    </SelectTrigger>
                    <SelectContent>
                      {prioridades.filter((p) => p.value !== '').map((p) => (
                        <SelectItem key={p.value} value={p.value}>{p.label}</SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <FieldError>{form.errors.priority}</FieldError>
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="todo-status">Status</Label>
                  <Select value={d.status} onValueChange={(v) => form.setData('status', v)}>
                    <SelectTrigger id="todo-status">
                      <SelectValue placeholder="Selecione" />
                    </SelectTrigger>
                    <SelectContent>
                      {statuses.filter((s) => s.value !== '').map((s) => (
                        <SelectItem key={s.value} value={s.value}>{s.label}</SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <FieldError>{form.errors.status}</FieldError>
                </Stack>
              </Grid>

              <Grid cols={1} gap={4} className="md:grid-cols-2">
                <Stack gap={1}>
                  <Label htmlFor="todo-date">
                    Início <RequiredMark />
                  </Label>
                  <Input
                    id="todo-date"
                    type="date"
                    value={d.date}
                    onChange={(e) => form.setData('date', e.target.value)}
                    required
                    aria-required
                    aria-invalid={form.errors.date ? true : undefined}
                    aria-describedby="todo-date-erro"
                  />
                  <FieldError id="todo-date-erro">{form.errors.date}</FieldError>
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="todo-end">Previsão de término</Label>
                  <Input
                    id="todo-end"
                    type="date"
                    min={d.date || undefined}
                    value={d.end_date}
                    onChange={(e) => form.setData('end_date', e.target.value)}
                    aria-invalid={form.errors.end_date || terminoAntes ? true : undefined}
                    aria-describedby="todo-end-ajuda"
                  />
                  {form.errors.end_date || terminoAntes ? (
                    <FieldError id="todo-end-ajuda">
                      {form.errors.end_date ?? 'O término está antes do início — confira as datas.'}
                    </FieldError>
                  ) : (
                    <p id="todo-end-ajuda" className="text-xs text-muted-foreground">Opcional.</p>
                  )}
                </Stack>
              </Grid>

              <Stack gap={1}>
                <Label htmlFor="todo-hours">Horas estimadas</Label>
                <Input
                  id="todo-hours"
                  inputMode="decimal"
                  maxLength={32}
                  value={d.estimated_hours}
                  onChange={(e) => form.setData('estimated_hours', e.target.value)}
                  placeholder="Ex: 4 ou 1,5"
                  className="max-w-xs"
                  aria-describedby="todo-hours-ajuda"
                  aria-invalid={form.errors.estimated_hours ? true : undefined}
                />
                {form.errors.estimated_hours ? (
                  <FieldError id="todo-hours-ajuda">{form.errors.estimated_hours}</FieldError>
                ) : (
                  <p id="todo-hours-ajuda" className="text-xs text-muted-foreground">Em horas. Opcional.</p>
                )}
              </Stack>

              <Stack gap={1}>
                <Label htmlFor="todo-desc">Descrição</Label>
                <Textarea
                  id="todo-desc"
                  rows={5}
                  value={d.description}
                  onChange={(e) => form.setData('description', e.target.value)}
                  placeholder="Detalhe o que precisa ser feito, critérios de aceite, contexto…"
                />
                <FieldError>{form.errors.description}</FieldError>
              </Stack>

              <Inline justify="end" gap={2} wrap className="pt-2">
                {form.isDirty && (
                  <span role="status" className="mr-auto text-xs text-muted-foreground">alterações não salvas</span>
                )}
                <Button type="button" variant="outline" asChild>
                  <Link href={voltarHref}>Cancelar</Link>
                </Button>
                <Button
                  type="submit"
                  disabled={form.processing || bloqueado}
                  className="gap-1.5"
                  aria-keyshortcuts="Control+S Meta+S"
                  aria-describedby={bloqueado ? 'todo-motivo' : undefined}
                  title={bloqueado ? motivoBloqueio : `Salvar (${atalho})`}
                >
                  <Save size={14} aria-hidden /> {form.processing ? 'Salvando…' : textoSalvar}
                  <kbd className="ml-1 hidden rounded border border-current/30 px-1 text-[10px] opacity-70 sm:inline">{atalho}</kbd>
                </Button>
              </Inline>
              {bloqueado && (
                <p id="todo-motivo" className="text-right text-xs text-muted-foreground">{motivoBloqueio}</p>
              )}
            </Stack>
          </form>
        </CardContent>
      </Card>
    </>
  );
}
