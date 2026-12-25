import type { Plan } from "@/types/api";

/** Frais fixes sans décimales inutiles : « 200 $ », « 50 $ », « 25 000 FC ». */
export function formatFee(plan: Plan): string {
  const amount = new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 2 }).format(plan.fee_amount / 100);
  return plan.fee_currency === "USD" ? `${amount} $` : `${amount} FC`;
}

/** Prix affiché en gros sur la carte : « 8 % », « 50 $ + 5 % », « 200 $ + 5 % ». */
export function planPrice(plan: Plan): string {
  return plan.billing === "NONE" ? plan.commission_label : `${formatFee(plan)} + ${plan.commission_label}`;
}

/** Ligne explicative sous le prix. */
export function planUnit(plan: Plan): string {
  switch (plan.billing) {
    case "PER_EVENT":
      return `${formatFee(plan)} par événement, ${plan.commission_label} par billet vendu`;
    case "MONTHLY":
      return `${formatFee(plan)} par mois, ${plan.commission_label} par billet vendu`;
    default:
      return plan.commission_bps === 0 ? "de commission" : "par billet vendu";
  }
}

/** Durée de mise à la une, pour l'organisateur. */
export function featuredLabel(plan: Plan): string | null {
  if (plan.featured === "DAYS" && plan.featured_days) return `À la une ${plan.featured_days} jours`;
  if (plan.featured === "SALE") return "À la une pendant toute la vente";
  return null;
}
