import assert from "node:assert/strict";
import { test } from "node:test";

import { i18n, resources } from "../src/i18n/config";
import {
  formatByteSize,
  formatDateTime,
  formatInteger,
  formatModuleDate,
} from "../src/i18n/format";
import {
  getIntlLocale,
  isSupportedLocale,
  localeFromCountry,
  normalizeLocale,
} from "../src/i18n/locale";
import { detectLocaleFromIp } from "../src/lib/geo-locale";
import {
  getStoredUserLocale,
  localeStorageKey,
  setStoredUserLocale,
} from "../src/lib/locale-storage";

function flattenKeys(value: unknown, prefix = ""): string[] {
  if (typeof value !== "object" || value === null || Array.isArray(value)) {
    return prefix ? [prefix] : [];
  }

  return Object.entries(value as Record<string, unknown>).flatMap(([key, child]) =>
    flattenKeys(child, prefix ? `${prefix}.${key}` : key),
  );
}

test("maps IP country codes to the automatic locale using only BR as pt-BR", () => {
  assert.equal(localeFromCountry("BR"), "pt-BR");
  assert.equal(localeFromCountry("br"), "pt-BR");
  assert.equal(localeFromCountry("US"), "en");
  assert.equal(localeFromCountry("AR"), "en");
  assert.equal(localeFromCountry("PT"), "en");
  assert.equal(localeFromCountry(""), "en");
  assert.equal(localeFromCountry(null), "en");
});

test("validates and normalizes supported locales", () => {
  assert.equal(isSupportedLocale("pt-BR"), true);
  assert.equal(isSupportedLocale("en"), true);
  assert.equal(isSupportedLocale("pt"), false);
  assert.equal(isSupportedLocale("fr"), false);
  assert.equal(isSupportedLocale(null), false);

  assert.equal(normalizeLocale("pt-BR"), "pt-BR");
  assert.equal(normalizeLocale("pt_BR"), "pt-BR");
  assert.equal(normalizeLocale("pt"), "pt-BR");
  assert.equal(normalizeLocale("en-US"), "en");
  assert.equal(normalizeLocale(" EN "), "en");
  assert.equal(normalizeLocale("pt-PT"), null);
  assert.equal(normalizeLocale("es-AR"), null);
  assert.equal(normalizeLocale(""), null);
  assert.equal(normalizeLocale(null), null);
});

test("maps supported locales to Intl locales", () => {
  assert.equal(getIntlLocale("pt-BR"), "pt-BR");
  assert.equal(getIntlLocale("en"), "en-US");
});

test("initializes i18next with pt-BR fallback and no HTML escaping interpolation", async () => {
  assert.equal(i18n.isInitialized, true);
  const fallbackLng = i18n.options.fallbackLng;
  assert.ok(Array.isArray(fallbackLng) ? fallbackLng.includes("pt-BR") : fallbackLng === "pt-BR");
  assert.equal(i18n.options.supportedLngs?.includes("pt-BR"), true);
  assert.equal(i18n.options.supportedLngs?.includes("en"), true);
  assert.equal(i18n.options.interpolation?.escapeValue, false);

  await i18n.changeLanguage("en");
  assert.equal(i18n.t("settings.language.title"), "Language");
  assert.equal(i18n.t("settings.modules.summary.hidden", { count: 1 }), "1 hidden column");
  assert.equal(i18n.t("settings.modules.summary.hidden", { count: 2 }), "2 hidden columns");
  await i18n.changeLanguage("pt-BR");
  assert.equal(i18n.t("settings.language.title"), "Idioma");
  assert.equal(i18n.t("settings.modules.summary.hidden", { count: 0 }), "0 colunas ocultas");
  assert.equal(i18n.t("settings.modules.summary.hidden", { count: 1 }), "1 coluna oculta");
  assert.equal(i18n.t("settings.modules.summary.hidden", { count: 2 }), "2 colunas ocultas");
});

test("formats dates, numbers and byte sizes according to the requested locale", () => {
  assert.equal(formatModuleDate("2026-12-27", "pt-BR"), "27/12/2026");
  assert.equal(formatModuleDate("2026-12-27", "en"), "12/27/2026");
  assert.equal(formatInteger(1234, "pt-BR"), "1.234");
  assert.equal(formatInteger(1234, "en"), "1,234");
  assert.equal(formatByteSize(1536, "pt-BR"), "1,5 KB");
  assert.equal(formatByteSize(1536, "en"), "1.5 KB");
  assert.equal(formatByteSize(20 * 1024 * 1024, "pt-BR"), "20 MB");
  assert.equal(formatByteSize(Number.NaN, "en"), "—");
  assert.equal(formatDateTime(null, "pt-BR"), "—");
  assert.equal(formatDateTime("invalid-date", "en"), "—");
  assert.match(formatDateTime("2026-12-27T12:00:00.000Z", "pt-BR"), /2026/);
});

test("translates File Center resources with interpolation and plurals in both locales", async () => {
  await i18n.changeLanguage("pt-BR");
  assert.equal(i18n.t("files.title"), "Central de Arquivos");
  assert.equal(i18n.t("files.root"), "Raiz");
  assert.equal(i18n.t("files.counts.files", { count: 0, value: "0" }), "0 arquivos");
  assert.equal(i18n.t("files.counts.files", { count: 1, value: "1" }), "1 arquivo");
  assert.equal(i18n.t("files.counts.files", { count: 3, value: "3" }), "3 arquivos");
  assert.equal(i18n.t("files.upload.submit", { count: 2, value: "2" }), "Enviar 2 arquivos");
  assert.equal(
    i18n.t("files.validation.tooLarge", { max: formatByteSize(20 * 1024 * 1024, "pt-BR") }),
    "O arquivo excede o limite de 20 MB.",
  );

  await i18n.changeLanguage("en");
  assert.equal(i18n.t("files.title"), "File Center");
  assert.equal(i18n.t("files.root"), "Root");
  assert.equal(i18n.t("files.counts.files", { count: 0, value: "0" }), "0 files");
  assert.equal(i18n.t("files.counts.files", { count: 1, value: "1" }), "1 file");
  assert.equal(i18n.t("files.counts.files", { count: 3, value: "3" }), "3 files");
  assert.equal(i18n.t("files.upload.submit", { count: 2, value: "2" }), "Upload 2 files");
  assert.equal(
    i18n.t("files.validation.tooLarge", { max: formatByteSize(20 * 1024 * 1024, "en") }),
    "The file exceeds the 20 MB limit.",
  );
  await i18n.changeLanguage("pt-BR");
});

test("keeps exact key parity between pt-BR and en resources", () => {
  const ptKeys = flattenKeys(resources["pt-BR"].translation).sort();
  const enKeys = flattenKeys(resources.en.translation).sort();

  assert.ok(ptKeys.length > 0);
  assert.deepEqual(enKeys, ptKeys);
});

test("stores user locale only for an authenticated user and key", () => {
  const data = new Map<string, string>();
  const storage = {
    getItem: (key: string) => data.get(key) ?? null,
    setItem: (key: string, value: string) => {
      data.set(key, value);
    },
  };

  assert.equal(localeStorageKey("user-1"), "werp.locale.user-1");
  assert.equal(getStoredUserLocale(null, storage), null);
  assert.equal(getStoredUserLocale("", storage), null);
  assert.equal(setStoredUserLocale(null, "en", storage), false);
  assert.equal(setStoredUserLocale("user-1", "en", storage), true);
  assert.equal(data.get("werp.locale.user-1"), "en");
  assert.equal(getStoredUserLocale("user-1", storage), "en");
  assert.equal(getStoredUserLocale("user-2", storage), null);
  data.set("werp.locale.user-3", "pt-br");
  assert.equal(getStoredUserLocale("user-3", storage), null);
});

test("detects locale from IP country and falls back to en on errors/timeouts", async () => {
  const brFetch = (async () =>
    new Response(JSON.stringify({ success: true, country_code: "BR" }), {
      status: 200,
      headers: { "content-type": "application/json" },
    })) as typeof fetch;
  const usFetch = (async () =>
    new Response(JSON.stringify({ success: true, country_code: "US" }), {
      status: 200,
      headers: { "content-type": "application/json" },
    })) as typeof fetch;
  const failingFetch = (async () => {
    throw new Error("network unavailable");
  }) as typeof fetch;
  const hangingFetch = (() => new Promise<Response>(() => {})) as typeof fetch;

  assert.equal(await detectLocaleFromIp({ fetchImpl: brFetch, useCache: false }), "pt-BR");
  assert.equal(await detectLocaleFromIp({ fetchImpl: usFetch, useCache: false }), "en");
  assert.equal(await detectLocaleFromIp({ fetchImpl: failingFetch, useCache: false }), "en");
  assert.equal(
    await detectLocaleFromIp({ fetchImpl: hangingFetch, timeoutMs: 20, useCache: false }),
    "en",
  );
});
