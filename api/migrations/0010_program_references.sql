-- The references of an activity in POTA, LLOTA and PPER (FR-ACT-9), such as {"POTA": ["AR-0001"], "LLOTA": [], "PPER": []}.
-- Null for an activity without these references.
ALTER TABLE activities ADD COLUMN program_references JSON NULL AFTER description;
