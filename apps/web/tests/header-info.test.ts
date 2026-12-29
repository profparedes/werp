import assert from "node:assert/strict";
import { test } from "node:test";

import {
  formatCnpj,
  formatMemberSince,
  formatPlan,
  formatUserStatus,
} from "../src/lib/header-info";

test("formats CNPJ digits and preserves unmasked values with a fallback", () => {
  assert.equal(formatCnpj("48712905000164"), "48.712.905/0001-64");
  assert.equal(formatCnpj("48.712.905/0001-64"), "48.712.905/0001-64");
  assert.equal(formatCnpj("  "), "Não informado");
  assert.equal(formatCnpj(null), "Não informado");
  assert.equal(formatCnpj(undefined), "Não informado");
  assert.equal(formatCnpj("123"), "123");
});

test("maps known plan values to friendly labels and falls back to raw values", () => {
  assert.equal(formatPlan("mvp"), "MVP");
  assert.equal(formatPlan("PRO"), "Profissional");
  assert.equal(formatPlan("custom-plan"), "custom-plan");
  assert.equal(formatPlan(""), "—");
  assert.equal(formatPlan(null), "—");
});

test("formats member since dates in pt-BR and handles missing or invalid values", () => {
  assert.equal(formatMemberSince("2026-12-27T15:30:00Z"), "27/12/2026");
  assert.equal(formatMemberSince(""), "—");
  assert.equal(formatMemberSince(null), "—");
  assert.equal(formatMemberSince("not-a-date"), "—");
});

test("labels user active status in Portuguese", () => {
  assert.equal(formatUserStatus(true), "Ativo");
  assert.equal(formatUserStatus(false), "Inativo");
});
