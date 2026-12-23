CREATE SEQUENCE brajanek_reschedules_id_seq;
CREATE TABLE brajanek_reschedules (
    id integer DEFAULT nextval('brajanek_reschedules_id_seq'::text) NOT NULL,
    eventid integer NOT NULL
        CONSTRAINT brajanek_reschedules_eventid_fkey REFERENCES events (id) ON DELETE CASCADE ON UPDATE CASCADE,
    userid integer DEFAULT NULL
        CONSTRAINT brajanek_reschedules_userid_fkey REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE,
    cdate bigint NOT NULL,
    old_end bigint NOT NULL,
    new_end bigint NOT NULL,
    reason text NOT NULL,
    PRIMARY KEY (id)
);
CREATE INDEX brajanek_reschedules_eventid_idx ON brajanek_reschedules (eventid);
CREATE INDEX brajanek_reschedules_userid_cdate_idx ON brajanek_reschedules (userid, cdate);

INSERT INTO dbinfo (keytype, keyvalue) VALUES ('dbversion_LMSBrajanekPlugin', '2026122300');
