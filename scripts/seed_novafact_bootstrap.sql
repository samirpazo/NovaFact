-- =============================================================================
-- NovaFact Bootstrap Minimal Data Seed Script
-- Target Database: nova_structural_test (or nova_core production DB)
-- Environment: Local / Demo / Staging
-- Secrets Policy: NO real secrets, passwords, tokens, or private keys.
-- All credentials (McrSolUser, McrSolPassword, McrCertificatePassword,
-- McrClientId, McrClientSecret, McrEncryptedSecret) MUST remain NULL.
-- Idempotent: Safe to execute multiple times (ON CONFLICT DO NOTHING)
-- =============================================================================

\set ON_ERROR_STOP on

BEGIN;

-- 1. McrCompanyConfig (1 record - Audited Non-Sensitive Source Data)
INSERT INTO "McrCompanyConfig" (
    "McrCompanyConfigID",
    "McrRuc",
    "McrBusinessName",
    "McrTradeName",
    "McrUbigeo",
    "McrDepartment",
    "McrProvince",
    "McrDistrict",
    "McrUrbanization",
    "McrAddress",
    "McrSolUser",
    "McrSolPassword",
    "McrCertificateName",
    "McrCertificatePassword",
    "McrClientId",
    "McrClientSecret",
    "McrEnvironment",
    "McrLogoPath",
    "McrCurrencyCode",
    "McrIgvRate",
    "McrIpmRate",
    "McrTotalTaxRate",
    "McrSpecialTaxRegime",
    "McrPhone",
    "McrEmail",
    "McrIsActive",
    "SecStatus",
    "CreateUserId",
    "CreateDate"
) VALUES (
    1,
    '20123456789',
    'NOVACORE DIGITAL S.A.C.S.',
    'NOVACORE',
    '150122',
    'Lima',
    'Lima',
    'Miraflores',
    'S/N',
    'Costa Verde',
    NULL,
    NULL,
    'LLAMA-PE-CERTIFICADO-DEMO-10711109728.pfx',
    NULL,
    NULL,
    NULL,
    'beta',
    NULL,
    'PEN',
    16.0,
    2.0,
    18.0,
    false,
    '999 888 777',
    'demo@novafact.example',
    true,
    true,
    1,
    CURRENT_TIMESTAMP
) ON CONFLICT ("McrCompanyConfigID") DO NOTHING;

-- 2. McrEstablishment (1 record - DEFAULT Establishment)
INSERT INTO "McrEstablishment" (
    "McrEstablishmentID",
    "McrCompanyConfigID",
    "McrExternalCode",
    "McrSunatCode",
    "McrName",
    "McrTradeName",
    "McrAddress",
    "McrAddressReference",
    "McrUbigeo",
    "McrDepartment",
    "McrProvince",
    "McrDistrict",
    "McrCountryCode",
    "McrPhone",
    "McrEmail",
    "McrIsDefault",
    "McrIsActive",
    "SecStatus",
    "CreateUserId",
    "CreateDate"
) VALUES (
    1,
    1,
    'DEFAULT',
    '0000',
    'Sede Principal',
    'NOVACORE',
    'Av. Principal 123',
    NULL,
    '200110',
    'Piura',
    'Piura',
    'La Unión',
    'PE',
    '987 654 321',
    'sede@novafact.example',
    true,
    true,
    true,
    1,
    CURRENT_TIMESTAMP
) ON CONFLICT ("McrEstablishmentID") DO NOTHING;

-- 3. McrSeries (6 records - 01/F001, 03/B001, 07/F001, 08/F001, 09/T001, 31/V001)
INSERT INTO "McrSeries" (
    "McrSeriesID",
    "McrCompanyConfigID",
    "McrEstablishmentID",
    "McrDocumentType",
    "McrSeriesCode",
    "McrNextCorrelative",
    "McrIsActive",
    "SecStatus",
    "CreateUserId",
    "CreateDate"
) VALUES 
(1, 1, 1, '01', 'F001', 1, true, true, 1, CURRENT_TIMESTAMP),
(2, 1, 1, '03', 'B001', 1, true, true, 1, CURRENT_TIMESTAMP),
(3, 1, 1, '07', 'F001', 1, true, true, 1, CURRENT_TIMESTAMP),
(4, 1, 1, '08', 'F001', 1, true, true, 1, CURRENT_TIMESTAMP),
(5, 1, 1, '09', 'T001', 1, true, true, 1, CURRENT_TIMESTAMP),
(6, 1, 1, '31', 'V001', 1, true, true, 1, CURRENT_TIMESTAMP)
ON CONFLICT ("McrSeriesID") DO NOTHING;

-- 4. McrApiClient (1 record - nova-restaurant)
INSERT INTO "McrApiClient" (
    "McrApiClientID",
    "McrCode",
    "McrName",
    "McrIsActive",
    "SecStatus",
    "CreateUserId",
    "CreateDate"
) VALUES (
    1,
    'nova-erp',
    'Nova ERP Agro',
    true,
    true,
    1,
    CURRENT_TIMESTAMP
) ON CONFLICT ("McrApiClientID") DO NOTHING;

-- 5. McrWebhookSubscription (1 record - 8 integration events, disabled until HMAC configured)
INSERT INTO "McrWebhookSubscription" (
    "McrWebhookSubscriptionID",
    "McrApiClientID",
    "McrCompanyConfigID",
    "McrUrl",
    "McrIsEnabled",
    "McrEncryptedSecret",
    "McrEventTypes",
    "McrCreatedAt",
    "McrUpdatedAt"
) VALUES (
    1,
    1,
    1,
    'http://127.0.0.1:8080/api/integrations/novafact/webhook',
    false,
    NULL,
    '["document.awaiting_sunat", "document.accepted", "document.accepted_with_observations", "document.rejected", "document.reconciliation_pending", "document.manual_review", "document.failed", "document.void_accepted"]'::jsonb,
    CURRENT_TIMESTAMP,
    CURRENT_TIMESTAMP
) ON CONFLICT ("McrWebhookSubscriptionID") DO NOTHING;

-- 6. Sequence Adjustments (Synchronize sequences after explicit ID inserts)
SELECT setval(pg_get_serial_sequence('"McrCompanyConfig"', 'McrCompanyConfigID'), COALESCE((SELECT MAX("McrCompanyConfigID") FROM "McrCompanyConfig"), 1));
SELECT setval(pg_get_serial_sequence('"McrEstablishment"', 'McrEstablishmentID'), COALESCE((SELECT MAX("McrEstablishmentID") FROM "McrEstablishment"), 1));
SELECT setval(pg_get_serial_sequence('"McrSeries"', 'McrSeriesID'), COALESCE((SELECT MAX("McrSeriesID") FROM "McrSeries"), 1));
SELECT setval(pg_get_serial_sequence('"McrApiClient"', 'McrApiClientID'), COALESCE((SELECT MAX("McrApiClientID") FROM "McrApiClient"), 1));
SELECT setval(pg_get_serial_sequence('"McrWebhookSubscription"', 'McrWebhookSubscriptionID'), COALESCE((SELECT MAX("McrWebhookSubscriptionID") FROM "McrWebhookSubscription"), 1));

COMMIT;
