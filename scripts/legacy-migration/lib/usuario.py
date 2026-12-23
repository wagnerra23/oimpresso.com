"""Quem fica como autor (`created_by`) do que a carga grava.

Antes, o padrão era o usuário 1, que em produção é da WR2 (business 1). Uma carga de outra
empresa ficava no nome dele, e o `--created-by` do import-vendas nem chegava no INSERT.

Regra:
- Com `--created-by N`, o usuário N tem de ser da empresa alvo. Se não for, a carga para
  antes de gravar.
- Sem `--created-by`, usa o usuário mais antigo da empresa alvo. Se a empresa não tiver
  usuário, a carga para.
"""

from __future__ import annotations

import os


class UsuarioForaDaEmpresa(RuntimeError):
    pass


def created_by_do_ambiente() -> int | None:
    """Valor padrão do `--created-by`: a variável CREATED_BY, ou nenhum (escolhe na empresa)."""
    v = (os.environ.get("CREATED_BY") or "").strip()
    return int(v) if v else None


def usuario_da_empresa(cur, business_id: int, created_by: int | None) -> int:
    """Devolve o id do usuário que assina a carga, sempre da empresa `business_id`.

    `cur` é um cursor pymysql (dict ou tupla).
    """
    def _um(sql, params):
        cur.execute(sql, params)
        row = cur.fetchone()
        if row is None:
            return None
        return row if not isinstance(row, dict) else tuple(row.values())

    if created_by is not None:
        row = _um("SELECT business_id FROM users WHERE id=%s", (created_by,))
        if row is None:
            raise UsuarioForaDaEmpresa(f"o usuário {created_by} não existe")
        if row[0] is None or int(row[0]) != int(business_id):
            raise UsuarioForaDaEmpresa(
                f"o usuário {created_by} é da empresa {row[0]}, não da {business_id}: "
                "a carga não grava no nome de usuário de outra empresa")
        return int(created_by)

    row = _um("SELECT id FROM users WHERE business_id=%s AND deleted_at IS NULL ORDER BY id LIMIT 1",
              (business_id,))
    if row is None:
        raise UsuarioForaDaEmpresa(
            f"a empresa {business_id} não tem usuário: informe --created-by com um usuário dela")
    return int(row[0])
