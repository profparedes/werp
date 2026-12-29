import assert from "node:assert/strict";
import { test } from "node:test";

import {
  clampColumnWidth,
  DEFAULT_COLUMN_WIDTH,
  INTERNAL_COLUMN_FALLBACK_WIDTH,
  isInternalDataTableColumn,
  KEYBOARD_RESIZE_STEP,
  MIN_COLUMN_WIDTH,
  resizeColumnWidthByKeyboard,
  resizeColumnWidthFromPointer,
  resolveColumnLabel,
  resolveDefaultColumnWidth,
} from "../src/components/data-table/sizing";

test("clamps column widths to the minimum and rounds values", () => {
  assert.equal(clampColumnWidth(10), MIN_COLUMN_WIDTH);
  assert.equal(clampColumnWidth(120.6), 121);
  assert.equal(clampColumnWidth(100, 140), 140);
  assert.equal(clampColumnWidth(Number.NaN), MIN_COLUMN_WIDTH);
  assert.equal(clampColumnWidth(Number.POSITIVE_INFINITY), MIN_COLUMN_WIDTH);
});

test("resolves default widths from meta, size and fallback", () => {
  assert.equal(resolveDefaultColumnWidth({ meta: { defaultWidth: 220 } }), 220);
  assert.equal(resolveDefaultColumnWidth({ size: 180 }), 180);
  assert.equal(resolveDefaultColumnWidth({ meta: { defaultWidth: 200 }, size: 180 }), 200);
  assert.equal(resolveDefaultColumnWidth({}), DEFAULT_COLUMN_WIDTH);
  assert.equal(resolveDefaultColumnWidth({ meta: { defaultWidth: 20 } }), MIN_COLUMN_WIDTH);
  assert.equal(resolveDefaultColumnWidth({ meta: { defaultWidth: 128.4 } }), 128);
});

test("keeps internal slot columns compact and identifies their prefix", () => {
  assert.equal(isInternalDataTableColumn("__data_table_extra"), true);
  assert.equal(isInternalDataTableColumn("__data_table_select"), true);
  assert.equal(isInternalDataTableColumn("name"), false);

  assert.equal(
    resolveDefaultColumnWidth({ id: "__data_table_extra", meta: { defaultWidth: 400 } }),
    INTERNAL_COLUMN_FALLBACK_WIDTH,
  );
  assert.equal(resolveDefaultColumnWidth({ id: "__data_table_actions", size: 136 }), 136);
});

test("computes live pointer widths from start width and delta", () => {
  assert.equal(resizeColumnWidthFromPointer(200, 0), 200);
  assert.equal(resizeColumnWidthFromPointer(200, 35), 235);
  assert.equal(resizeColumnWidthFromPointer(200, -100), 100);
  assert.equal(resizeColumnWidthFromPointer(200, -500), MIN_COLUMN_WIDTH);
  assert.equal(resizeColumnWidthFromPointer(120, Number.NaN), 120);
});

test("adjusts widths by keyboard in 16px steps and clamps at the minimum", () => {
  assert.equal(resizeColumnWidthByKeyboard(200, "ArrowRight"), 200 + KEYBOARD_RESIZE_STEP);
  assert.equal(resizeColumnWidthByKeyboard(200, "ArrowLeft"), 200 - KEYBOARD_RESIZE_STEP);
  assert.equal(resizeColumnWidthByKeyboard(MIN_COLUMN_WIDTH, "ArrowLeft"), MIN_COLUMN_WIDTH);
  assert.equal(resizeColumnWidthByKeyboard(80, "ArrowLeft", 16), MIN_COLUMN_WIDTH);
  assert.equal(resizeColumnWidthByKeyboard(200, "Enter"), null);
  assert.equal(resizeColumnWidthByKeyboard(200, "ArrowUp"), null);
});

test("resolves accessible column labels from meta, header and id", () => {
  assert.equal(
    resolveColumnLabel({ id: "name", meta: { label: "Nome" }, header: "Header" }),
    "Nome",
  );
  assert.equal(resolveColumnLabel({ id: "name", header: "Nome" }), "Nome");
  assert.equal(resolveColumnLabel({ id: "name", header: () => null }), "name");
  assert.equal(resolveColumnLabel({ id: "name", header: "   " }), "name");
});
