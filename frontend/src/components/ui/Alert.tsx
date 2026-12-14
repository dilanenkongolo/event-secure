type AlertProps = {
  tone?: "error" | "success" | "info";
  children: React.ReactNode;
};

const tones = {
  error: "border-danger/40 bg-danger/10 text-danger",
  success: "border-brand/30 bg-lime text-foreground",
  info: "border-line bg-soft text-foreground",
};

export function Alert({ tone = "info", children }: AlertProps) {
  return (
    <div role={tone === "error" ? "alert" : "status"} className={`rounded-lg border px-4 py-3 text-sm ${tones[tone]}`}>
      {children}
    </div>
  );
}
