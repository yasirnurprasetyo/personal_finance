import assert from "node:assert/strict";
import { describe, it } from "node:test";
import {
  compareDecimalStrings,
  diffDecimalStrings,
  formatIdr,
  parseDecimalToCents,
  sumDecimalStrings,
} from "../lib/format";
import { canActorManageTransactions } from "../lib/roles";
import {
  buildUnifiedFilterSearchParams,
  calculateJournalBalance,
  resolveTransactionStatusLabel,
  UNIFIED_TRANSACTION_TYPE_LABELS,
  validateIncomeExpenseForm,
  validateJournalForm,
  validateTransferForm,
} from "../lib/transactions";

describe("Decimal arithmetic & IDR formatting", () => {
  it("preserves exact decimal precision using BigInt cents without floating point drift", () => {
    assert.equal(parseDecimalToCents("0.1"), BigInt(10));
    assert.equal(parseDecimalToCents("0.2"), BigInt(20));
    assert.equal(sumDecimalStrings(["0.10", "0.20"]), "0.30");
    assert.equal(sumDecimalStrings(["1500000.75", "249999.25"]), "1750000.00");
    assert.equal(diffDecimalStrings("1000000.00", "250000.25"), "749999.75");
    assert.equal(compareDecimalStrings("1000.00", "1000"), 0);
    assert.equal(compareDecimalStrings("1000.01", "1000.00"), 1);
    assert.equal(formatIdr("2500000.75"), "Rp\u00a02.500.000,75");
  });
});

describe("Income & Expense form validation", () => {
  it("rejects missing required fields and zero/negative amount", () => {
    const errors = validateIncomeExpenseForm(
      {
        transaction_date: "",
        amount: "0",
        category_id: "",
        cash_bank_account_id: "",
        payment_method_id: "",
      },
      "INCOME",
    );

    assert.ok(errors.transaction_date);
    assert.ok(errors.amount);
    assert.ok(errors.category_id);
    assert.ok(errors.cash_bank_account_id);
    assert.ok(errors.payment_method_id);
  });

  it("passes when all required fields are valid", () => {
    const errors = validateIncomeExpenseForm(
      {
        transaction_date: "2026-12-22",
        amount: "1250000.50",
        category_id: "cat-1",
        cash_bank_account_id: "cb-1",
        payment_method_id: "pm-1",
      },
      "EXPENSE",
    );

    assert.deepEqual(errors, {});
  });
});

describe("Transfer form validation", () => {
  it("rejects identical source and destination accounts", () => {
    const errors = validateTransferForm({
      transaction_date: "2026-12-22",
      source_account_id: "cb-1",
      destination_account_id: "cb-1",
      amount: "500000",
    });

    assert.ok(errors.destination_account_id);
    assert.equal(errors.source_account_id, undefined);
    assert.equal(errors.amount, undefined);
  });

  it("rejects zero amount and passes valid distinct transfer", () => {
    const zeroErrors = validateTransferForm({
      transaction_date: "2026-12-22",
      source_account_id: "cb-1",
      destination_account_id: "cb-2",
      amount: "0",
    });
    assert.ok(zeroErrors.amount);

    const validErrors = validateTransferForm({
      transaction_date: "2026-12-22",
      source_account_id: "cb-1",
      destination_account_id: "cb-2",
      amount: "500000.00",
    });
    assert.deepEqual(validErrors, {});
  });
});

describe("General journal validation & balance calculation", () => {
  it("computes debit, credit, difference, and balanced flag accurately", () => {
    const unbalanced = calculateJournalBalance([
      { account_id: "acc-1", description: "", debit: "100000", credit: "0" },
      { account_id: "acc-2", description: "", debit: "0", credit: "75000" },
    ]);
    assert.equal(unbalanced.totalDebit, "100000.00");
    assert.equal(unbalanced.totalCredit, "75000.00");
    assert.equal(unbalanced.difference, "25000.00");
    assert.equal(unbalanced.isBalanced, false);

    const balanced = calculateJournalBalance([
      { account_id: "acc-1", description: "", debit: "100000.25", credit: "0" },
      { account_id: "acc-2", description: "", debit: "0", credit: "100000.25" },
    ]);
    assert.equal(balanced.totalDebit, "100000.25");
    assert.equal(balanced.totalCredit, "100000.25");
    assert.equal(balanced.difference, "0.00");
    assert.equal(balanced.isBalanced, true);
  });

  it("rejects fewer than 2 lines, inactive accounts, dual-sided lines, and unbalanced posting", () => {
    const tooFew = validateJournalForm(
      {
        journal_date: "2026-12-22",
        description: "Test",
        lines: [{ account_id: "acc-1", description: "", debit: "100", credit: "0" }],
      },
      true,
    );
    assert.ok(tooFew.headerErrors.lines);
    assert.equal(tooFew.hasErrors, true);

    const invalidLines = validateJournalForm(
      {
        journal_date: "2026-12-22",
        description: "Test",
        lines: [
          { account_id: "acc-inactive", description: "", debit: "100", credit: "100" },
          { account_id: "acc-2", description: "", debit: "0", credit: "0" },
        ],
        activeAccountIds: new Set(["acc-2"]),
      },
      true,
    );
    assert.ok(invalidLines.lineErrors[0]);
    assert.ok(invalidLines.lineErrors[1]);
    assert.equal(invalidLines.hasErrors, true);

    const unbalancedDraftAllowed = validateJournalForm(
      {
        journal_date: "2026-12-22",
        description: "Draft sementara",
        lines: [
          { account_id: "acc-1", description: "", debit: "50000", credit: "0" },
          { account_id: "acc-2", description: "", debit: "0", credit: "30000" },
        ],
        activeAccountIds: new Set(["acc-1", "acc-2"]),
      },
      false,
    );
    assert.equal(unbalancedDraftAllowed.headerErrors.lines, undefined);
    assert.deepEqual(unbalancedDraftAllowed.lineErrors, {});
    assert.equal(unbalancedDraftAllowed.hasErrors, false);

    const unbalancedPostRejected = validateJournalForm(
      {
        journal_date: "2026-12-22",
        description: "Siap post",
        lines: [
          { account_id: "acc-1", description: "", debit: "50000", credit: "0" },
          { account_id: "acc-2", description: "", debit: "0", credit: "30000" },
        ],
        activeAccountIds: new Set(["acc-1", "acc-2"]),
      },
      true,
    );
    assert.ok(unbalancedPostRejected.headerErrors.lines);
    assert.equal(unbalancedPostRejected.hasErrors, true);
  });
});

describe("Transaction RBAC helpers", () => {
  it("grants management to OWNER, ADMIN, MEMBER and restricts VIEWER to read-only", () => {
    assert.equal(canActorManageTransactions("OWNER"), true);
    assert.equal(canActorManageTransactions("ADMIN"), true);
    assert.equal(canActorManageTransactions("MEMBER"), true);
    assert.equal(canActorManageTransactions("VIEWER"), false);
    assert.equal(canActorManageTransactions(null), false);
    assert.equal(canActorManageTransactions(undefined), false);
  });
});

describe("Unified transaction list filters & status resolution (Phase 7C)", () => {
  it("serializes combined server-side filter parameters accurately", () => {
    const query = buildUnifiedFilterSearchParams({
      search: "INV-2026",
      type: "GENERAL_JOURNAL",
      status: "REVERSED",
      date_from: "2026-12-01",
      date_to: "2026-12-31",
      min_amount: "50000",
      max_amount: "500000",
      category_id: "cat-uuid",
      cash_bank_account_id: "cb-uuid",
      related_party_id: "party-uuid",
      created_by: "user-uuid",
      page: 2,
    });

    assert.equal(query.get("search"), "INV-2026");
    assert.equal(query.get("type"), "GENERAL_JOURNAL");
    assert.equal(query.get("status"), "REVERSED");
    assert.equal(query.get("date_from"), "2026-12-01");
    assert.equal(query.get("date_to"), "2026-12-31");
    assert.equal(query.get("min_amount"), "50000");
    assert.equal(query.get("max_amount"), "500000");
    assert.equal(query.get("category_id"), "cat-uuid");
    assert.equal(query.get("cash_bank_account_id"), "cb-uuid");
    assert.equal(query.get("related_party_id"), "party-uuid");
    assert.equal(query.get("created_by"), "user-uuid");
    assert.equal(query.get("page"), "2");
  });

  it("maps derived reversal status and unified Indonesian type labels", () => {
    assert.equal(resolveTransactionStatusLabel("DRAFT", false), "Draft");
    assert.equal(resolveTransactionStatusLabel("POSTED", false), "Diposting");
    assert.equal(resolveTransactionStatusLabel("POSTED", true), "Dibalikkan");
    assert.equal(UNIFIED_TRANSACTION_TYPE_LABELS.INCOME, "Pemasukan");
    assert.equal(UNIFIED_TRANSACTION_TYPE_LABELS.EXPENSE, "Pengeluaran");
    assert.equal(UNIFIED_TRANSACTION_TYPE_LABELS.TRANSFER, "Transfer");
    assert.equal(UNIFIED_TRANSACTION_TYPE_LABELS.GENERAL_JOURNAL, "Jurnal Umum");
  });
});
