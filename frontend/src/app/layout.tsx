import type { Metadata } from "next";
import { IBM_Plex_Mono, IBM_Plex_Sans, Inter } from "next/font/google";
import { SiteFooter } from "@/components/layout/SiteFooter";
import { SiteHeader } from "@/components/layout/SiteHeader";
import { AuthProvider } from "@/features/auth/AuthProvider";
import { ContactFloat } from "@/features/contact/ContactFloat";
import "./globals.css";

/** Texte courant */
const inter = Inter({
  variable: "--font-inter",
  subsets: ["latin"],
});

/** Titres */
const plexSans = IBM_Plex_Sans({
  variable: "--font-plex-sans",
  subsets: ["latin"],
  weight: ["500", "600", "700"],
});

/** Références de billets et montants */
const plexMono = IBM_Plex_Mono({
  variable: "--font-plex-mono",
  subsets: ["latin"],
  weight: ["500"],
});

export const metadata: Metadata = {
  title: {
    default: "EVENT SECURE",
    template: "%s · EVENT SECURE",
  },
  description: "Plateforme sécurisée de billetterie événementielle.",
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html
      lang="fr"
      className={`${inter.variable} ${plexSans.variable} ${plexMono.variable} h-full antialiased`}
    >
      <body className="flex min-h-full flex-col">
        <AuthProvider>
          <SiteHeader />
          <div className="flex flex-1 flex-col">{children}</div>
          <SiteFooter />
          <ContactFloat />
        </AuthProvider>
      </body>
    </html>
  );
}
