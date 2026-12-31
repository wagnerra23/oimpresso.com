// @docvault
//   tela: /essentials/todo/edit
//   module: Essentials
//   status: implementada
//   stories: US-ESSE-001
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/TodoEditTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Skeleton } from '@/Components/ui/skeleton';
import EssentialsFalhaDeCarga from '../_components/EssentialsFalhaDeCarga';
import OsDaTarefa, { type OsLigada } from '../_components/OsDaTarefa';
import TodoFormulario, { type CamposTodo, type OpcaoTodo } from '../_components/TodoFormulario';

interface UserOption { id: number; label: string; }

interface TodoDetail {
  id: number;
  task_id: string | null;
  task: string;
  description: string | null;
  status: string | null;
  priority: string | null;
  date: string | null;
  end_date: string | null;
  estimated_hours: string | null;
  assigned_user_ids: number[];
  os: OsLigada | null;
  /** Ligada a uma OS que a pessoa não vê: o formulário não manda o par, para não desfazer a ligação. */
  os_oculta: boolean;
}

interface Props {
  todo: TodoDetail;
  users: UserOption[];
  ordens?: OsLigada[];
  statuses: OpcaoTodo[];
  priorities: OpcaoTodo[];
  can: { add: boolean; edit: boolean; delete: boolean; assign: boolean };
}

const toDateInput = (value: string | null): string => {
  if (!value) return '';
  // Recebe "Y-m-d H:i" do backend — pega só a parte Y-m-d
  return value.slice(0, 10);
};

export default function TodoEdit({ todo, users, ordens, statuses, priorities, can }: Props) {
  const form = useForm<CamposTodo>({
    task: todo.task,
    users: todo.assigned_user_ids,
    priority: todo.priority ?? '',
    status: todo.status ?? 'new',
    date: toDateInput(todo.date),
    end_date: toDateInput(todo.end_date),
    estimated_hours: todo.estimated_hours ?? '',
    description: todo.description ?? '',
    os_tipo: todo.os?.tipo ?? null,
    os_id: todo.os?.id ?? null,
  });
  const [os, setOs] = useState<OsLigada | null>(todo.os);

  const escolherOs = (nova: OsLigada | null) => {
    setOs(nova);
    form.setData('os_tipo', nova?.tipo ?? null);
    form.setData('os_id', nova?.id ?? null);
  };

  return (
    <>
      <Head title={`Editar tarefa ${todo.task_id ?? ''}`} />
      <TodoFormulario
        form={form}
        titulo="Editar tarefa"
        subtitulo={todo.task_id ? <span className="font-mono">{todo.task_id}</span> : undefined}
        voltarHref={`/essentials/todo/${todo.id}`}
        usuarios={users}
        podeAtribuir={can.assign}
        statuses={statuses}
        prioridades={priorities}
        campoOs={
          <EssentialsFalhaDeCarga titulo="Não foi possível carregar as Ordens de Serviço." data="ordens" fallback={<Skeleton className="h-10 w-full" />}>
            <Deferred data="ordens" fallback={<Skeleton className="h-10 w-full" />}>
              <OsDaTarefa
                ordens={ordens ?? []}
                escolhida={os}
                oculta={todo.os_oculta}
                onChange={escolherOs}
                erro={form.errors.os_id ?? form.errors.os_tipo}
              />
            </Deferred>
          </EssentialsFalhaDeCarga>
        }
        textoSalvar="Salvar alterações"
        enviar={() => {
          form.transform(({ os_tipo, os_id, ...resto }) => (todo.os_oculta ? resto : { ...resto, os_tipo, os_id }));
          form.put(`/essentials/todo/${todo.id}`, {
            onSuccess: () => toast.success('Tarefa atualizada.'),
            onError: () => toast.error('Não foi possível salvar. Corrija os campos destacados.'),
          });
        }}
      />
    </>
  );
}

TodoEdit.layout = (page: ReactNode) => (
  <AppShellV2 title="Editar tarefa" breadcrumbItems={[
    { label: 'Essentials' },
    { label: 'Tarefas', href: '/essentials/todo' },
    { label: 'Editar' },
  ]}>
    {page}
  </AppShellV2>
);
