// O que a tela da Equipe sabe da função "Criar e mudar tarefa na tela"; nulo com tudo desligado.
import type { Pessoa, Pode } from '../../Desenvolvimento/_components/comum';

export interface RecursosDaTela { tarefa: boolean; fila: boolean; ia: boolean; horas: boolean; versoes: boolean; aprovar: boolean; conferencia: boolean; dono: boolean; pessoas: Pessoa[]; /** login ou primeiro nome, em minúsculas => nome */ nomes: Record<string, string>; pode: Pode; modelos: Record<string, string>; equipes: Array<{ id: number; nome: string }> }
export const quemFaz = (pessoas: Pessoa[]) => [...pessoas.map((p) => ({ value: p.usuario, label: p.nome })), { value: 'claude', label: 'O Claude tenta primeiro' }];
