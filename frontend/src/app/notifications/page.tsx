import type { Metadata } from "next";
import { NotificationList } from "@/features/notifications/NotificationList";

export const metadata: Metadata = { title: "Notifications" };

export default function Page() {
  return (
    <main className="mx-auto w-full max-w-3xl px-4 py-10 sm:px-6">
      <h1 className="mb-6 text-3xl font-semibold tracking-tight">Notifications</h1>
      <NotificationList />
    </main>
  );
}
