-- Proveedor uses SoftDeletes; mandatory technical dependency, no fixture alteration.
ALTER TABLE providers ADD COLUMN deleted_at TIMESTAMP NULL;
