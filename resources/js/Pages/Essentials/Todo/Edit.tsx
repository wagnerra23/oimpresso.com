// @docvault
//   tela: /essentials/todo/edit
//   module: Essentials
//   status: implementada
//   stories: US-ESSE-001
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/TodoEditTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, useForm } from '@inertiajs/react';
import { type ReactNode } from 'react';
import { toast } from 'sonner';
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
}

interface Props {
  todo: TodoDetail;
  users: UserOption[];
  statuses: OpcaoTodo[];
  priorities: OpcaoTodo[];
  can: { add: boolean; edit: boolean; delete: boolean; assign: boolean };
}

const toDateInput = (value: string | null): string => {
  if (!value) return '';
  // Recebe "Y-m-d H:i" do backend — pega só a parte Y-m-d
  return value.slice(0, 10);
};

export default function TodoEdit({ todo, users, statuses, priorities, can }: Props) {
  const form = useForm<CamposTodo>({
    task: todo.task,
    users: todo.assigned_user_ids,
    priority: todo.priority ?? '',
    status: todo.status ?? 'new',
    date: toDateInput(todo.date),
    end_date: toDateInput(todo.end_date),
    estimated_hours: todo.estimated_hours ?? '',
    description: todo.description ?? '',
  });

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
        textoSalvar="Salvar alterações"
        enviar={() =>
          form.put(`/essentials/todo/${todo.id}`, {
            onSuccess: () => toast.success('Tarefa atualizada.'),
            onError: () => toast.error('Não foi possível salvar. Corrija os campos destacados.'),
          })
        }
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
