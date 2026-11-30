-- Companion to 111 for executive_delegations. 048 now declares the two
-- membership keys as plain foreign keys so the distinctness CHECK can exist on
-- MySQL 8.0.16+; this migration brings databases installed from the earlier
-- ON DELETE CASCADE definition to the same shape.
--
-- Drop and add stay in separate statements: one ALTER that drops and re-adds
-- the same constraint name fails with errno 121.

ALTER TABLE executive_delegations
  DROP FOREIGN KEY fk_executive_delegation_delegator,
  DROP FOREIGN KEY fk_executive_delegation_delegate;

ALTER TABLE executive_delegations
  ADD CONSTRAINT fk_executive_delegation_delegator
    FOREIGN KEY (delegator_membership_id) REFERENCES executive_memberships(id);

ALTER TABLE executive_delegations
  ADD CONSTRAINT fk_executive_delegation_delegate
    FOREIGN KEY (delegate_membership_id) REFERENCES executive_memberships(id);
