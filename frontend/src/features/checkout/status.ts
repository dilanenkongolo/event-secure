import type { OrderStatus, PaymentStatus } from "@/types/api";

export const orderStatusLabel: Record<OrderStatus, string> = {
  PENDING: "En attente de paiement",
  PAID: "Payée",
  EXPIRED: "Expirée",
  CANCELLED: "Annulée",
  REFUNDED: "Remboursée",
};

export const orderStatusTone: Record<OrderStatus, string> = {
  PENDING: "bg-soft text-foreground",
  PAID: "bg-lime text-foreground",
  EXPIRED: "bg-soft text-muted",
  CANCELLED: "bg-soft text-muted",
  REFUNDED: "bg-soft text-muted",
};

export const paymentStatusLabel: Record<PaymentStatus, string> = {
  INITIATED: "Initialisé",
  PENDING: "En attente de confirmation",
  SUCCEEDED: "Confirmé",
  FAILED: "Échoué",
  DISPUTED: "En vérification par nos équipes",
  REFUNDED: "Remboursé",
};

/**
 * N'autorise la redirection vers la page de paiement que si l'URL est en HTTPS
 * (agrégateur) ou sur notre propre domaine (simulateur de développement).
 */
export function safePaymentUrl(raw: string | null): string | null {
  if (!raw) return null;
  try {
    const url = new URL(raw, window.location.origin);
    if (url.protocol === "https:" || url.hostname === window.location.hostname) return url.toString();
  } catch {
    // URL invalide : refusée
  }
  return null;
}
