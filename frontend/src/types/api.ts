/** Types des réponses de l'API Laravel /api/v1. */

export type Currency = "CDF" | "USD";

export type RoleName = "client" | "organizer" | "controller" | "admin";

export type EventStatus = "DRAFT" | "PUBLISHED" | "CANCELLED" | "ENDED";

/** Phase calculée par l'API sur les dates : la billetterie ferme au début de l'événement. */
export type EventPhase = "UPCOMING" | "ONGOING" | "ENDED" | "CANCELLED";

export type User = {
  uuid: string;
  name: string;
  email: string;
  email_verified: boolean;
  status: "ACTIVE" | "SUSPENDED";
  mfa_enabled: boolean;
  /** Rôle à privilèges : la MFA doit être activée pour accéder à son espace. */
  mfa_required: boolean;
  roles: RoleName[];
  organizer?: {
    uuid: string;
    company_name: string;
    status: "PENDING" | "APPROVED" | "REJECTED" | "SUSPENDED";
  } | null;
};

export type Venue = {
  uuid: string;
  name: string;
  address: string | null;
  city: string;
  capacity?: number | null;
};

export type EventCategory = {
  slug: string;
  name: string;
};

export type TicketType = {
  uuid: string;
  name: string;
  description: string | null;
  /** Montant en unités mineures (centimes). */
  price: number;
  currency: Currency;
  max_per_order: number;
  sale_starts_at: string | null;
  sale_ends_at: string | null;
  available: number;
  on_sale: boolean;
  quantity_total?: number;
  quantity_sold?: number;
  quantity_reserved?: number;
};

export type EventSummary = {
  uuid: string;
  title: string;
  description: string | null;
  status: EventStatus;
  phase: EventPhase;
  /** Commandes acceptées : événement publié et pas encore terminé (vente possible pendant l'événement). */
  sales_open: boolean;
  starts_at: string;
  ends_at: string;
  doors_open_at: string | null;
  venue?: Venue;
  category?: EventCategory;
  organizer?: { company_name: string };
  ticket_types?: TicketType[];
  published_at?: string | null;
  /** Mis en avant dans « À la une » (formules Premium et Abonnement). */
  is_featured?: boolean;
  /** Vue organisateur : formule de l'événement, frais Premium et fin de la mise à la une. */
  plan?: { code: PlanCode; name: string; commission_label: string };
  plan_charge?: { uuid: string; status: PlanChargeStatus; amount: number; currency: Currency } | null;
  featured_until?: string | null;
};

// ---------- Formules organisateur (M12) ----------

export type PlanCode = "DISCOVERY" | "STANDARD" | "PREMIUM" | "SUBSCRIPTION";

export type Plan = {
  code: PlanCode;
  name: string;
  tagline: string | null;
  /** Commission en points de base (500 = 5 %). */
  commission_bps: number;
  commission_label: string;
  /** Frais fixes en unités mineures (20000 = 200 $). */
  fee_amount: number;
  fee_currency: Currency;
  billing: "NONE" | "PER_EVENT" | "MONTHLY";
  /** DAYS : à la une pendant featured_days jours ; SALE : pendant toute la vente. */
  featured: "NONE" | "DAYS" | "SALE";
  featured_days: number | null;
  max_events: number | null;
  max_tickets_per_event: number | null;
  mobile_money_only: boolean;
  features: string[];
  is_active: boolean;
  updated_at: string | null;
};

export type PlanChargeStatus = "PENDING" | "PAID" | "CANCELLED";

export type PlanCharge = {
  uuid: string;
  kind: "PER_EVENT" | "MONTHLY";
  status: PlanChargeStatus;
  amount: number;
  currency: Currency;
  plan?: { code: PlanCode; name: string };
  event?: { uuid: string; title: string } | null;
  period_starts_at: string | null;
  period_ends_at: string | null;
  paid_at: string | null;
  created_at: string | null;
  /** Vue administrateur. */
  organizer?: { company_name: string };
  payment_reference?: string | null;
  marked_paid_by?: string | null;
};

export type Billing = {
  subscription: { period_starts_at: string; active_until: string | null } | null;
  charges: PlanCharge[];
};

export type CursorPage<T> = {
  data: T[];
  meta: {
    per_page: number;
    next_cursor: string | null;
    prev_cursor: string | null;
  };
};

export type Resource<T> = { data: T };

/** Réponse de POST /auth/login : session ouverte, ou second facteur attendu. */
export type LoginResponse = Resource<User> | { mfa_required: true };

export type MfaStatus = {
  enabled: boolean;
  required: boolean;
  confirmed_at: string | null;
  recovery_codes_remaining: number;
};

export type MfaSetup = {
  secret: string;
  otpauth_uri: string;
  /** QR Code SVG en data URI (affiché par <img>, jamais injecté dans le DOM). */
  qr_svg: string;
};

/** Erreurs de validation Laravel (HTTP 422). */
export type ValidationErrors = Record<string, string[]>;

// ---------- Commandes et paiements (M5, M6) ----------

export type OrderStatus = "PENDING" | "PAID" | "EXPIRED" | "CANCELLED" | "REFUNDED";

export type PaymentStatus = "INITIATED" | "PENDING" | "SUCCEEDED" | "FAILED" | "DISPUTED" | "REFUNDED";

export type PaymentMethod = {
  code: string;
  name: string;
  channel: "MOBILE_MONEY" | "CREDIT_CARD";
  currencies: Currency[];
  /** Devise réellement débitée pour cette commande (CinetPay RDC : CDF). */
  charge_currency: Currency;
};

/** Conversion appliquée au paiement d'une commande en USD (estimation avant lancement). */
export type PaymentConversion = {
  from: Currency;
  to: Currency;
  rate: string | null;
  effective_at: string | null;
  amount: number | null;
};

export type ExchangeRate = {
  uuid: string;
  base: Currency;
  quote: Currency;
  rate: string;
  source: "manual" | "command" | "seed";
  effective_at: string;
  author: string | null;
};

export type Payment = {
  uuid: string;
  method: string;
  status: PaymentStatus;
  /** Montant réellement débité (en CDF si la commande en USD a été convertie). */
  amount: number;
  currency: Currency;
  order_amount: number;
  order_currency: Currency;
  /** Taux figé au lancement (CDF pour 1 USD), ou null sans conversion. */
  exchange_rate: string | null;
  /** Présente tant que la tentative est ouverte. */
  payment_url: string | null;
  payer_phone: string | null;
  paid_at: string | null;
  created_at: string;
};

export type Order = {
  uuid: string;
  reference: string;
  status: OrderStatus;
  payable: boolean;
  currency: Currency;
  /** Total en unités mineures, calculé par le serveur. */
  total_amount: number;
  expires_at: string;
  paid_at: string | null;
  created_at: string;
  event?: {
    uuid: string;
    title: string;
    starts_at: string;
    venue: { name: string; city: string } | null;
  };
  tickets_count?: number;
  items?: { ticket_type: { uuid: string; name: string }; attendee_name: string; unit_price: number }[];
  payments?: Payment[];
};

// ---------- Billets (M7) ----------

export type TicketStatus = "VALID" | "USED" | "CANCELLED";

export type Ticket = {
  uuid: string;
  reference: string;
  attendee_name: string;
  status: TicketStatus;
  category?: string;
  order_reference?: string;
  event?: {
    uuid: string;
    title: string;
    starts_at: string;
    doors_open_at: string | null;
    venue: { name: string; city: string } | null;
  };
  issued_at: string;
  used_at: string | null;
};

// ---------- Contrôle d'accès (M8) ----------

export type ScanResult = "ACCEPTED" | "ALREADY_USED" | "INVALID" | "WRONG_EVENT" | "CANCELLED" | "NOT_ASSIGNED";

export type ControllerEvent = {
  uuid: string;
  title: string;
  starts_at: string;
  ends_at: string;
  venue: { name: string; city: string } | null;
  gate: string | null;
  scan_opens_at: string;
  scan_closes_at: string;
  scan_open: boolean;
  entries: number;
  expected: number;
};

export type ScanVerdict = {
  result: ScanResult;
  message: string;
  ticket?: { reference: string; attendee_name: string; category: string };
  first_scan?: { scanned_at: string; gate: string; controller: string | null } | null;
  event?: { title: string | null; starts_at: string | null };
};

export type ScanHistoryItem = {
  uuid: string;
  result: ScanResult;
  gate: string;
  scanned_at: string;
  event: string | null;
  ticket: { reference: string; attendee_name: string } | null;
};

export type ControllerAssignment = {
  agent: { uuid: string; name: string; email: string };
  gate: string | null;
  entries: number;
};

export type AccessStats = {
  tickets: { valid: number; used: number; cancelled: number };
  scans: Record<ScanResult, number>;
};

export type NotificationLevel = "info" | "success" | "warning" | "danger";

export type AppNotification = {
  id: string;
  kind: string;
  title: string;
  body: string;
  url: string | null;
  level: NotificationLevel;
  read_at: string | null;
  created_at: string;
};
