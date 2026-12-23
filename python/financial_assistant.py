#!/usr/bin/env python3
"""Generate transparent personal-finance insights from the user's saved records."""
from __future__ import annotations

import json
import sys
from collections import Counter, defaultdict
from datetime import date
from decimal import Decimal, InvalidOperation


def amount(value: object) -> Decimal:
    try:
        return Decimal(str(value))
    except (InvalidOperation, TypeError, ValueError):
        return Decimal("0")


def money(value: Decimal) -> float:
    return round(float(value), 2)


def analyze(payload: dict) -> dict:
    today = date.fromisoformat(payload["today"])
    period_start = date.fromisoformat(payload.get("period_start", today.replace(day=1).isoformat()))
    period_end = date.fromisoformat(payload.get("period_end", today.replace(day=28).isoformat()))
    previous_period_start = date.fromisoformat(payload.get("previous_period_start", period_start.isoformat()))
    previous_period_end = date.fromisoformat(payload.get("previous_period_end", period_start.isoformat()))
    expenses = payload.get("expenses", [])
    previous_expenses = payload.get("previous_expenses", [])
    monthly_income = amount(payload.get("monthly_income", 0))
    budget = amount(payload.get("budget", 0))
    current_total = sum((amount(item.get("amount")) for item in expenses), Decimal("0"))
    previous_total = sum((amount(item.get("amount")) for item in previous_expenses), Decimal("0"))

    by_category: dict[str, Decimal] = defaultdict(Decimal)
    recurring: Counter[str] = Counter()
    for item in expenses:
        label = (item.get("category") or "بدون تصنيف").strip()
        by_category[label] += amount(item.get("amount"))
        title = " ".join((item.get("title") or "").lower().split())
        if title:
            recurring[title] += 1

    days_in_month = max((period_end - period_start).days, 1)
    days_elapsed = min(max((today - period_start).days + 1, 1), days_in_month)
    previous_month_days = max((previous_period_end - previous_period_start).days, 1)
    average_daily = current_total / days_elapsed
    projected = average_daily * days_in_month
    top_category = max(by_category, key=by_category.get) if by_category else None
    category_delta = []
    previous_by_category: dict[str, Decimal] = defaultdict(Decimal)
    for item in previous_expenses:
        previous_by_category[(item.get("category") or "بدون تصنيف").strip()] += amount(item.get("amount"))
    for label, total in by_category.items():
        old = previous_by_category.get(label, Decimal("0"))
        if old > 0 and total > old:
            category_delta.append({
                "name": label,
                "percent": round(float((total - old) / old * 100), 1),
                "total": money(total),
            })
    category_delta.sort(key=lambda item: item["percent"], reverse=True)

    alerts = []
    if budget > 0:
        ratio = current_total / budget
        if ratio >= 1:
            alerts.append({"level": "danger", "text": "تجاوز إنفاقك الميزانية المحددة لهذا الشهر."})
        elif ratio >= Decimal("0.9"):
            alerts.append({"level": "warning", "text": "استهلكت 90% أو أكثر من ميزانيتك الشهرية."})
        elif ratio >= Decimal("0.75"):
            alerts.append({"level": "warning", "text": "وصل استهلاك الميزانية إلى 75%."})
    if previous_total > 0 and current_total / days_elapsed > previous_total / previous_month_days * Decimal("1.25"):
        alerts.append({"level": "warning", "text": "إنفاق الشهر الحالي أعلى من الشهر السابق بأكثر من 25%."})

    insights = []
    if top_category:
        share = by_category[top_category] / current_total
        insights.append(f"أعلى تصنيف إنفاقًا هو {top_category} بنسبة {round(float(share * 100))}% من مصروفاتك هذا الشهر.")
    if category_delta:
        first = category_delta[0]
        insights.append(f"مصروفات {first['name']} أعلى بنسبة {first['percent']}% مقارنة بالشهر السابق.")
    insights.append(f"متوسط إنفاقك اليومي حتى الآن {money(average_daily)}.")
    if budget > 0:
        remaining = max(budget - current_total, Decimal("0"))
        insights.append(f"المتبقي من ميزانيتك {money(remaining)} من أصل {money(budget)}.")
        if current_total > budget and top_category:
            insights.append(f"راجع مصروفات {top_category} لتقليل تجاوز الميزانية.")
    if monthly_income > 0:
        savings_rate = max(Decimal("0"), (monthly_income - current_total) / monthly_income * 100)
        insights.append(f"نسبة الادخار التقديرية من دخل هذا الشهر {round(float(savings_rate), 1)}%.")
    repeated = sorted((name for name, count in recurring.items() if count > 1))

    return {
        "month_spending": money(current_total),
        "previous_month_spending": money(previous_total),
        "average_daily": money(average_daily),
        "projected_month_end": money(projected),
        "budget": money(budget),
        "budget_remaining": money(max(budget - current_total, Decimal("0"))),
        "top_category": top_category,
        "category_increases": category_delta[:3],
        "repeated_expenses": repeated[:5],
        "alerts": alerts,
        "insights": insights,
        "note": "هذه تقديرات مبنية على العمليات التي سجلتها، وليست ضمانًا لمصروفات المستقبل.",
    }


def main() -> int:
    try:
        payload = json.load(sys.stdin)
        result = analyze(payload)
        print(json.dumps(result, ensure_ascii=False))
        return 0
    except (ValueError, KeyError, TypeError) as exc:
        print(json.dumps({"error": f"تعذر تحليل البيانات المالية: {exc}"}, ensure_ascii=False), file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
