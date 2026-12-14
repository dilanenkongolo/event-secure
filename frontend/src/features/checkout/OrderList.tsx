"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonPrimary } from "@/components/ui/styles";
import { orderStatusLabel, orderStatusTone } from "@/features/checkout/status";
import { useSignedIn } from "@/features/checkout/useSignedIn";
import { api } from "@/lib/api-client";
import { formatDateTime, formatMoney } from "@/lib/format";
import type { CursorPage, Order } from "@/types/api";

export function OrderList() {
  const user = useSignedIn();
  const [orders, setOrders] = useState<Order[] | undefined>();
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!user) return;
    let cancelled = false;
    api<CursorPage<Order>>("/orders")
      .then((page) => !cancelled && setOrders(page.data))
      .catch((e: Error) => !cancelled && setError(e.message));
    return () => {
      cancelled = true;
    };
  }, [user]);

  if (error) return <Alert tone="error">{error}</Alert>;
  if (orders === undefined) return <div className="h-48 animate-pulse rounded-2xl bg-soft" />;

  if (orders.length === 0) {
    return (
      <div className="flex flex-col items-start gap-4 rounded-2xl border border-line p-6">
        <p className="text-muted">Vous n’avez encore passé aucune commande.</p>
        <Link href="/evenements" className={buttonPrimary}>
          Voir les événements
        </Link>
      </div>
    );
  }

  return (
    <ul className="divide-y divide-line rounded-2xl border border-line">
      {orders.map((order) => (
        <li key={order.uuid}>
          <Link href={`/commandes/${order.uuid}`} className="flex flex-wrap items-center gap-3 p-4 hover:bg-soft">
            <div className="flex min-w-0 flex-col">
              <span className="truncate font-medium">{order.event?.title}</span>
              <span className="text-xs text-muted">
                {order.reference} · {order.tickets_count} billet(s) · {formatDateTime(order.created_at)}
              </span>
            </div>
            <span className={`ml-auto rounded-full px-3 py-1 text-xs font-medium ${orderStatusTone[order.status]}`}>
              {orderStatusLabel[order.status]}
            </span>
            <span className="w-32 text-right font-semibold">{formatMoney(order.total_amount, order.currency)}</span>
          </Link>
        </li>
      ))}
    </ul>
  );
}
