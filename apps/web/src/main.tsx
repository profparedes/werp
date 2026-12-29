import { StrictMode } from "react";
import { QueryClientProvider } from "@tanstack/react-query";
import { createRoot } from "react-dom/client";

import "./index.css";
import App from "./App";
import { initializeAutoLocale } from "@/i18n";
import { queryClient } from "@/lib/query-client";
import { initSentry } from "@/lib/sentry";

async function bootstrap() {
  initSentry();

  // Wait for the IP-based locale before the first render to avoid a wrong-language flash.
  try {
    await initializeAutoLocale();
  } catch {
    // Locale resolution never blocks the app; i18next already falls back to pt-BR.
  }

  createRoot(document.getElementById("root")!).render(
    <StrictMode>
      <QueryClientProvider client={queryClient}>
        <App />
      </QueryClientProvider>
    </StrictMode>,
  );
}

void bootstrap();
