#!/usr/bin/env python3
"""
jana-ragas-runner.py — adapter Python pro canary daily 06:00 UTC (US-COPI-116).

Roda como subprocess no workflow .github/workflows/jana-ragas-canary.yml.
NÃO instala lib `ragas` Python (PHP-side já faz via RagasJudgeService).
Este runner usa apenas stdlib (json, subprocess, argparse, pathlib) pra evitar
pip install em cada CI run (boot rápido + zero supply-chain risk).

Fluxo:
  1. Invoca `php artisan jana:ragas-ci-eval --json` (fonte da verdade RAGAS)
  2. Lê baseline JSON (governance/jana-ragas-baseline.json)
  3. Calcula delta percentual por métrica vs baseline
  4. Detecta regressões > threshold (default 5%)
  5. Output JSON canônico pra workflow consumir + step summary

Output shape:
  {
    "gate_status": "pass" | "fail",
    "mode": "mock" | "real",
    "cost_usd": 0.0,
    "regression_threshold_pct": 5.0,
    "n_questions": 100,
    "baseline_n_questions": 100,
    "metrics_diff": [
      {"metric": "faithfulness", "current": 0.85, "baseline": 0.84, "delta_pct": +1.19, "status": "ok"},
      {"metric": "answer_relevancy", "current": 0.70, "baseline": 0.82, "delta_pct": -14.63, "status": "regression"}
    ],
    "regressions": [
      {"metric": "answer_relevancy", "current": 0.70, "baseline": 0.82, "delta_pct": -14.63}
    ]
  }

Exit code:
  0 = canary OK (nenhuma regressão > threshold)
  1 = pelo menos uma métrica regrediu > threshold
  2 = erro estrutural (artisan falhou, baseline ausente, etc)

US-COPI-116 · Refs: ADR 0094 §4 (loop fechado por métrica) · ADR 0035 (stack IA)
"""

from __future__ import annotations

import argparse
import json
import os
import subprocess
import sys
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

# Métricas avaliadas (subset do que jana:ragas-ci-eval emite — só essas 2 são gate).
# Context precision/recall ficam fora (W22 marca como info-only).
TRACKED_METRICS = [
    ("faithfulness", "faithfulness_avg"),
    ("answer_relevancy", "relevancy_avg"),
]

# Tolerância mínima por métrica, em %. A efetiva é max(--threshold-pct, este piso),
# então um dispatch com tolerância maior continua valendo.
# answer_relevancy = 10%: decisão [W] 2026-12-15. Com o juiz gpt-6-luna o mesmo eval
# deu 0.690 · 0.710 · 0.741 no mesmo dia (runs 49548790535 · 49548778669 · 49551168614),
# ruído de ~7% entre execuções idênticas; com 5% o canary reprovaria em dia aleatório.
# faithfulness segue no default (cravou 1.000 nas três).
METRIC_MIN_THRESHOLD_PCT = {
    "answer_relevancy": 10.0,
}


def run_artisan_eval(mode: str) -> dict[str, Any]:
    """Invoca `php artisan jana:ragas-ci-eval --json` e retorna o report parseado."""
    cmd = [
        "php",
        "artisan",
        "jana:ragas-ci-eval",
        "--json",
        f"--mode={mode}",
    ]
    print(f"[runner] Executando: {' '.join(cmd)}", file=sys.stderr)
    proc = subprocess.run(
        cmd,
        capture_output=True,
        text=True,
        cwd=os.getcwd(),
    )
    # Salva raw eval pra artifact (workflow upload)
    Path("ragas-eval.json").write_text(proc.stdout, encoding="utf-8")
    # Diagnóstico SEMPRE visível (2026-09-01, run 33499344761): os Log::warning do judge
    # ([RAGAS] key ausente / HTTP 4xx / exception) saem no stderr do artisan com rc=0 —
    # só imprimir stderr em rc fora de {0,1} deixou um dia all-zero indiagnosticável no CI.
    if proc.stderr:
        for line in proc.stderr.strip().splitlines()[-20:]:
            print(f"[artisan-stderr] {line}", file=sys.stderr)
    if proc.returncode not in (0, 1):
        # 0 = pass, 1 = fail-threshold (esperado). Qualquer outro = erro estrutural.
        print(f"[runner] artisan falhou rc={proc.returncode}", file=sys.stderr)
        print(proc.stderr, file=sys.stderr)
        sys.exit(2)
    try:
        return json.loads(proc.stdout)
    except json.JSONDecodeError as e:
        print(f"[runner] artisan output não-JSON: {e}", file=sys.stderr)
        print(proc.stdout[:500], file=sys.stderr)
        sys.exit(2)


def load_baseline(path: Path) -> dict[str, Any]:
    """Lê baseline JSON. Se ausente OU vazio, retorna estrutura zerada."""
    if not path.exists():
        print(f"[runner] Baseline ausente em {path} — usando zeros (primeiro run)", file=sys.stderr)
        return {}
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
        return data if isinstance(data, dict) else {}
    except json.JSONDecodeError as e:
        print(f"[runner] Baseline malformado: {e}", file=sys.stderr)
        sys.exit(2)


def calc_delta_pct(current: float, baseline: float) -> float:
    """Delta percentual relativo: (current - baseline) / baseline * 100.
    Trata baseline=0 como N/A (delta 0)."""
    if baseline <= 0:
        return 0.0
    return ((current - baseline) / baseline) * 100.0


def compute_diff(eval_report: dict, baseline: dict, threshold_pct: float) -> dict[str, Any]:
    """Calcula diff por métrica + lista de regressões."""
    metrics_diff = []
    regressions = []
    baseline_metrics = baseline.get("metrics", {})

    for metric_name, eval_key in TRACKED_METRICS:
        current = float(eval_report.get(eval_key, 0.0))
        baseline_val = float(baseline_metrics.get(metric_name, {}).get("value", 0.0))
        delta = calc_delta_pct(current, baseline_val)
        # Regressão = delta NEGATIVO maior que threshold (em magnitude)
        metric_threshold = max(threshold_pct, METRIC_MIN_THRESHOLD_PCT.get(metric_name, 0.0))
        is_regression = baseline_val > 0 and delta < -metric_threshold
        status = "regression" if is_regression else "ok"
        entry = {
            "metric": metric_name,
            "current": round(current, 4),
            "baseline": round(baseline_val, 4),
            "delta_pct": round(delta, 2),
            "threshold_pct": metric_threshold,
            "status": status,
        }
        metrics_diff.append(entry)
        if is_regression:
            regressions.append(entry)

    return {"metrics_diff": metrics_diff, "regressions": regressions}


def update_baseline_file(path: Path, eval_report: dict) -> None:
    """Sobrescreve baseline com scores atuais. Só chamado se --update-baseline + workflow_dispatch."""
    now_iso = datetime.now(timezone.utc).isoformat(timespec="seconds")
    new_baseline = {
        "_meta": {
            "schema_version": "1.0",
            "description": "Baseline RAGAS canary Jana — recriado via workflow_dispatch jana-ragas-canary.yml (US-COPI-116). Não editar à mão; usar update_baseline=true no dispatch.",
            "regression_alert_pct_default": 5.0,
        },
        "metrics": {
            "faithfulness": {
                "value": round(float(eval_report.get("faithfulness_avg", 0.0)), 4),
                "last_updated": now_iso,
                "evaluated_questions": int(eval_report.get("n_questions", 0)),
                "mode": eval_report.get("mode", "unknown"),
            },
            "answer_relevancy": {
                "value": round(float(eval_report.get("relevancy_avg", 0.0)), 4),
                "last_updated": now_iso,
                "evaluated_questions": int(eval_report.get("n_questions", 0)),
                "mode": eval_report.get("mode", "unknown"),
            },
        },
    }
    # `_frescor` declara ao cron-watchdog que a data deste baseline não mede frescor
    # (ele só muda na recalibração). Recalibrar não pode apagar a declaração.
    try:
        anterior = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, ValueError):
        anterior = {}
    if isinstance(anterior, dict) and isinstance(anterior.get("_frescor"), dict):
        new_baseline = {"_frescor": anterior["_frescor"], **new_baseline}
    path.write_text(json.dumps(new_baseline, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    print(f"[runner] Baseline atualizada em {path}", file=sys.stderr)


def main() -> int:
    parser = argparse.ArgumentParser(description="Jana RAGAS canary runner (US-COPI-116)")
    parser.add_argument("--mode", default="mock", choices=["mock", "real"], help="Modo eval (mock=$0, real=~$0.06)")
    parser.add_argument("--baseline", required=True, type=Path, help="Path do baseline JSON")
    parser.add_argument("--threshold-pct", type=float, default=5.0, help="Tolerância regressão por métrica (default 5%%)")
    parser.add_argument("--output", required=True, type=Path, help="Path do output JSON canônico")
    parser.add_argument("--update-baseline", action="store_true", help="Sobrescreve baseline com scores deste run")
    args = parser.parse_args()

    # 1. Roda eval PHP-side
    eval_report = run_artisan_eval(args.mode)

    # Falha de MEDIÇÃO ≠ regressão (2026-09-01, run 33499344761: 51/51 perguntas com as
    # 2 métricas em 0.0 viraram "-100% de regressão"). Em modo real, all-zero com n>0 só
    # acontece quando o judge devolve 0.0 em TODAS as chamadas (fail-open do
    # RagasJudgeService: key ausente / HTTP / exception). Tratar como regressão mente o
    # diagnóstico; pior, com --update-baseline gravaria baseline 0.0 — que load_baseline
    # trata como "N/A, nunca alerta" (alarme morto pra sempre). Exit 2 = erro estrutural,
    # mesmo contrato do rc fora de {0,1} do artisan. Mock nunca zera (scores fixos).
    if eval_report.get("mode") == "real":
        n_q = int(eval_report.get("n_questions", 0))
        all_zero = all(float(eval_report.get(k, 0.0)) == 0.0 for _, k in TRACKED_METRICS)
        if n_q > 0 and all_zero:
            print(
                f"[runner] MEDIÇÃO FALHOU — modo real com TODAS as métricas 0.0 ({n_q} perguntas): "
                "o judge devolveu 0.0 em todas as chamadas (key/HTTP/exception — ver linhas "
                "[artisan-stderr] acima). Não é regressão; baseline NÃO foi tocado.",
                file=sys.stderr,
            )
            return 2

    # 2. Lê baseline (se ausente, diff vira no-op informativo)
    baseline = load_baseline(args.baseline)

    # 3. Calcula diff
    diff = compute_diff(eval_report, baseline, args.threshold_pct)

    # 4. Monta output canônico
    output = {
        "gate_status": "pass" if not diff["regressions"] else "fail",
        "mode": eval_report.get("mode", args.mode),
        "cost_usd": float(eval_report.get("cost_usd", 0.0)),
        "regression_threshold_pct": args.threshold_pct,
        "n_questions": int(eval_report.get("n_questions", 0)),
        "baseline_n_questions": int(
            baseline.get("metrics", {}).get("faithfulness", {}).get("evaluated_questions", 0)
        ),
        "metrics_diff": diff["metrics_diff"],
        "regressions": diff["regressions"],
        "ran_at": datetime.now(timezone.utc).isoformat(timespec="seconds"),
    }
    args.output.write_text(json.dumps(output, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")

    # 5. Update baseline se solicitado
    if args.update_baseline:
        update_baseline_file(args.baseline, eval_report)

    # 6. Exit code
    if output["gate_status"] == "fail":
        print(
            f"[runner] FAIL — {len(diff['regressions'])} regressão(ões) > {args.threshold_pct}%",
            file=sys.stderr,
        )
        return 1
    print(
        f"[runner] PASS — sem regressões > {args.threshold_pct}% "
        f"({len(diff['metrics_diff'])} métricas comparadas)",
        file=sys.stderr,
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())
