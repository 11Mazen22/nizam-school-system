-- PostgreSQL twin of 113_learner_only_reflection_write.sql.
--
-- `reflections.write` belongs to the learner alone. The administrator's
-- self-maintaining grant handed it to the administrator too, so an adult
-- account could author a learner's reflection. Revoke every non-learner grant;
-- reading stays with the staff roles that review reflections (reflections.view).
--
-- Idempotent: a database that never held the grant is left unchanged.

DELETE FROM role_permissions rp
USING permissions p, roles r
WHERE p.id = rp.permission_id
  AND r.id = rp.role_id
  AND p.code = 'reflections.write'
  AND r.code <> 'student';
