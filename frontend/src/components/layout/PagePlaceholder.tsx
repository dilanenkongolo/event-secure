type PagePlaceholderProps = {
  title: string;
  description: string;
};

/** Page provisoire affichée tant que la fonctionnalité n'est pas développée. */
export function PagePlaceholder({ title, description }: PagePlaceholderProps) {
  return (
    <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 px-6 py-24">
      <p className="text-sm font-semibold uppercase tracking-widest text-zinc-500">
        EVENT SECURE
      </p>
      <h1 className="text-3xl font-semibold tracking-tight">{title}</h1>
      <p className="text-lg text-zinc-600 dark:text-zinc-400">{description}</p>
    </main>
  );
}
