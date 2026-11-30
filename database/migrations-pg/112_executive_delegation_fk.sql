-- Companion to 111 for executive_delegations: 048 now uses plain references so
-- both engines end with the same keys and the distinctness CHECK survives.
-- Defaults are delete RESTRICT / update NO ACTION, matching the MySQL tree.

ALTER TABLE executive_delegations
  DROP CONSTRAINT IF EXISTS executive_delegations_delegator_membership_id_fkey;
ALTER TABLE executive_delegations
  DROP CONSTRAINT IF EXISTS executive_delegations_delegate_membership_id_fkey;

ALTER TABLE executive_delegations
  ADD CONSTRAINT executive_delegations_delegator_membership_id_fkey
    FOREIGN KEY (delegator_membership_id) REFERENCES executive_memberships(id);

ALTER TABLE executive_delegations
  ADD CONSTRAINT executive_delegations_delegate_membership_id_fkey
    FOREIGN KEY (delegate_membership_id) REFERENCES executive_memberships(id);
