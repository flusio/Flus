CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS pg_trgm;

CREATE TABLE jobs (
    id SERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    updated_at TIMESTAMPTZ NOT NULL,
    perform_at TIMESTAMPTZ NOT NULL,
    name TEXT NOT NULL DEFAULT '',
    args JSON NOT NULL DEFAULT '{}',
    frequency TEXT NOT NULL DEFAULT '',
    queue TEXT NOT NULL DEFAULT 'default',
    locked_at TIMESTAMPTZ,
    number_attempts BIGINT NOT NULL DEFAULT 0,
    last_error TEXT NOT NULL DEFAULT '',
    failed_at TIMESTAMPTZ
);

CREATE TABLE locks (
    key TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    expired_at TIMESTAMPTZ NOT NULL
);

CREATE TABLE tokens (
    token TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    expired_at TIMESTAMPTZ NOT NULL,
    invalidated_at TIMESTAMPTZ
);

CREATE TABLE altcha_used_challenges (
    signature TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    expired_at TIMESTAMPTZ NOT NULL
);

CREATE INDEX idx_altcha_used_challenges_expired_at ON altcha_used_challenges(expired_at);

CREATE TABLE users (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    email TEXT UNIQUE NOT NULL,
    username TEXT NOT NULL,
    password_hash TEXT NOT NULL,
    locale TEXT NOT NULL DEFAULT 'en_GB',
    avatar_filename TEXT,
    biography TEXT NOT NULL DEFAULT '',
    autoload_modal TEXT NOT NULL DEFAULT '',
    option_font_family TEXT NOT NULL DEFAULT 'default',
    option_text_size TEXT NOT NULL DEFAULT 'medium',
    option_color_scheme TEXT NOT NULL DEFAULT 'system',
    option_compact_mode BOOLEAN NOT NULL DEFAULT false,
    accept_contact BOOLEAN NOT NULL DEFAULT false,

    validated_at TIMESTAMPTZ,
    validation_token TEXT REFERENCES tokens ON DELETE SET NULL ON UPDATE CASCADE,
    email_invalidated_at TIMESTAMPTZ,
    reset_token TEXT REFERENCES tokens ON DELETE SET NULL ON UPDATE CASCADE,

    last_activity_at TIMESTAMPTZ NOT NULL DEFAULT date_trunc('second', NOW()),
    deletion_notified_at TIMESTAMPTZ,

    subscription_account_id TEXT,
    subscription_expired_at TIMESTAMPTZ
        NOT NULL
        DEFAULT date_trunc('second', NOW() + INTERVAL '1 month')
);

CREATE TABLE organisations (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    name TEXT NOT NULL,
    image_filename TEXT,
    open_invitation_token TEXT
);

CREATE UNIQUE INDEX idx_organisations_open_invitation_token ON organisations(open_invitation_token) WHERE open_invitation_token IS NOT NULL;

CREATE TABLE teams (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    type TEXT NOT NULL,
    organisation_id TEXT NOT NULL REFERENCES organisations ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX idx_teams_default ON teams(organisation_id) WHERE type = 'default';

CREATE TABLE team_memberships (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    role TEXT NOT NULL,
    user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE,
    team_id TEXT NOT NULL REFERENCES teams ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX idx_team_memberships ON team_memberships(user_id, team_id);
CREATE INDEX idx_team_memberships_team_id ON team_memberships(team_id);

CREATE TABLE organisation_events (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    type TEXT NOT NULL,

    organisation_id TEXT NOT NULL,
    organisation_name TEXT NOT NULL,

    actor_type TEXT NOT NULL,
    actor_user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE,
    actor_label TEXT,
    actor_erase_at TIMESTAMPTZ,

    target_type TEXT,
    target_user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE,
    target_label TEXT,
    target_erase_at TIMESTAMPTZ,

    invitation_id BIGINT,
    metadata JSONB NOT NULL DEFAULT '{}'
);

CREATE INDEX idx_organisation_events_organisation_id_created_at ON organisation_events(organisation_id, created_at);
CREATE INDEX idx_organisation_events_created_at ON organisation_events(created_at);
CREATE INDEX idx_organisation_events_actor_user_id ON organisation_events(actor_user_id) WHERE actor_user_id IS NOT NULL;
CREATE INDEX idx_organisation_events_target_user_id ON organisation_events(target_user_id) WHERE target_user_id IS NOT NULL;
CREATE INDEX idx_organisation_events_invitation_id ON organisation_events(invitation_id) WHERE invitation_id IS NOT NULL;
CREATE INDEX idx_organisation_events_actor_erase_at ON organisation_events(actor_erase_at) WHERE actor_erase_at IS NOT NULL;
CREATE INDEX idx_organisation_events_target_erase_at ON organisation_events(target_erase_at) WHERE target_erase_at IS NOT NULL;
CREATE INDEX idx_organisation_events_organisation_deleted ON organisation_events(created_at) WHERE type = 'organisation_deleted';

CREATE TABLE owners (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    type TEXT NOT NULL,
    user_id TEXT REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE,
    team_id TEXT REFERENCES teams ON DELETE CASCADE ON UPDATE CASCADE,

    CHECK (
        (type = 'user' AND user_id IS NOT NULL AND team_id IS NULL)
        OR (type = 'team' AND team_id IS NOT NULL AND user_id IS NULL)
        OR (type = 'system' AND user_id IS NULL AND team_id IS NULL)
    )
);

CREATE UNIQUE INDEX idx_owners_user_id ON owners(user_id);
CREATE UNIQUE INDEX idx_owners_team_id ON owners(team_id);

CREATE INDEX idx_users_email ON users(email);

CREATE TABLE feature_flags (
    id SERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    type TEXT NOT NULL,
    user_id TEXT REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX idx_feature_flags_type_user_id ON feature_flags(type, user_id);

CREATE TABLE sessions (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    scope TEXT NOT NULL DEFAULT 'browser',
    confirmed_password_at TIMESTAMPTZ,
    name TEXT NOT NULL,
    ip TEXT NOT NULL,
    user_id TEXT REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE,
    token TEXT UNIQUE REFERENCES tokens ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX idx_sessions_token ON sessions(token);

CREATE TABLE importations (
    id SERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    type TEXT NOT NULL,
    status TEXT NOT NULL,
    options JSON NOT NULL,
    error TEXT NOT NULL DEFAULT '',
    user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE exportations (
    id SERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    status TEXT NOT NULL,
    error TEXT NOT NULL DEFAULT '',
    filepath TEXT NOT NULL DEFAULT '',
    user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE fetch_logs (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    url TEXT NOT NULL,
    host TEXT NOT NULL,
    type TEXT NOT NULL DEFAULT 'link',
    ip TEXT
);

CREATE INDEX idx_fetch_logs_host_created_at ON fetch_logs(host, created_at);
CREATE INDEX idx_fetch_logs_created_at ON fetch_logs(created_at);

CREATE TABLE fetch_errors (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,

    url TEXT NOT NULL,
    type TEXT NOT NULL,
    code INTEGER NOT NULL,
    content TEXT NOT NULL
);

CREATE INDEX idx_fetch_errors_url ON fetch_errors USING hash(url);
CREATE INDEX idx_fetch_errors_created_at ON fetch_errors(created_at);

CREATE TABLE groups (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    name TEXT NOT NULL,
    user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX idx_groups_user_id_name ON groups(user_id, name);

CREATE TABLE collections (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    locked_at TIMESTAMPTZ,
    name TEXT NOT NULL,
    description TEXT NOT NULL DEFAULT '',
    type TEXT NOT NULL,
    is_public BOOLEAN NOT NULL DEFAULT false,
    image_filename TEXT,
    image_fetched_at TIMESTAMPTZ,
    user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE,
    owner_id TEXT NOT NULL REFERENCES owners ON DELETE CASCADE ON UPDATE CASCADE,
    group_id TEXT REFERENCES groups ON DELETE SET NULL ON UPDATE CASCADE,
    publication_frequency_per_year INTEGER NOT NULL DEFAULT 0,

    feed_url TEXT,
    feed_type TEXT,
    feed_site_url TEXT,
    feed_last_hash TEXT,
    feed_fetched_code INTEGER NOT NULL DEFAULT 0,
    feed_fetched_at TIMESTAMPTZ,
    feed_fetched_next_at TIMESTAMPTZ,
    feed_fetched_error TEXT,
    feed_fetched_failures_count INTEGER NOT NULL DEFAULT 0,
    feed_fetched_failing_since TIMESTAMPTZ,
    feed_fetched_stopped_at TIMESTAMPTZ,

    open_invitation_token TEXT,

    CONSTRAINT collections_owner_id_system_check CHECK (owner_id <> 'system' OR user_id IS NULL)
);

CREATE INDEX idx_collections_user_id ON collections(user_id);
CREATE INDEX idx_collections_owner_id ON collections(owner_id);
CREATE UNIQUE INDEX idx_collections_owner_id_journal ON collections(owner_id) WHERE type = 'journal';
CREATE INDEX idx_collections_feed_fetched_next_at ON collections(feed_fetched_next_at) WHERE feed_fetched_stopped_at IS NULL;
CREATE INDEX idx_collections_feed_url ON collections USING hash (feed_url);
CREATE INDEX idx_collections_image_filename_pattern ON collections(image_filename text_pattern_ops) WHERE image_filename IS NOT NULL;
CREATE UNIQUE INDEX idx_collections_open_invitation_token ON collections(open_invitation_token) WHERE open_invitation_token IS NOT NULL;

CREATE TABLE links (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    is_hidden BOOLEAN NOT NULL DEFAULT false,

    title TEXT NOT NULL,
    url TEXT NOT NULL,
    url_feeds JSON NOT NULL DEFAULT '[]',
    url_replies TEXT NOT NULL DEFAULT '',
    reading_time INTEGER NOT NULL DEFAULT 0,
    image_filename TEXT,
    tags JSONB NOT NULL DEFAULT '[]',
    origin TEXT NOT NULL DEFAULT '',
    origin_is_public BOOLEAN NOT NULL DEFAULT false,

    fetched_at TIMESTAMPTZ,
    fetched_code INTEGER NOT NULL DEFAULT 0,
    fetched_count INTEGER NOT NULL DEFAULT 0,
    fetched_retry_at TIMESTAMPTZ DEFAULT NULL,

    user_fetched_status TEXT NOT NULL DEFAULT 'unset',

    feed_entry_id TEXT,

    source_type TEXT NOT NULL DEFAULT '',
    source_resource_id TEXT,
    group_by_source BOOLEAN NOT NULL DEFAULT false,

    search_index TSVECTOR GENERATED ALWAYS AS (to_tsvector('french', title || ' ' || url)) STORED,
    url_hash TEXT GENERATED ALWAYS AS (encode(digest(url, 'sha256'), 'hex')) STORED,

    user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE,
    owner_id TEXT NOT NULL REFERENCES owners ON DELETE CASCADE ON UPDATE CASCADE,
    source_id TEXT REFERENCES collections ON DELETE SET NULL ON UPDATE CASCADE,

    CONSTRAINT links_owner_id_system_check CHECK (owner_id <> 'system' OR user_id IS NULL)
);

CREATE UNIQUE INDEX idx_links_owner_id_url_hash ON links(owner_id, url_hash) WHERE owner_id <> 'system';
CREATE INDEX idx_links_user_id ON links(user_id) WHERE user_id IS NOT NULL;
CREATE INDEX idx_links_url_hash ON links USING hash(url_hash);
CREATE INDEX idx_links_feed_entry_id ON links USING hash(feed_entry_id);
CREATE INDEX idx_links_url ON links USING gin (url gin_trgm_ops);
CREATE INDEX idx_links_origin ON links USING gin (origin gin_trgm_ops) WHERE origin != '';
CREATE INDEX idx_links_source_id ON links(source_id) WHERE source_id IS NOT NULL;
CREATE INDEX idx_links_fetched_at ON links(fetched_at) WHERE fetched_at IS NULL;
CREATE INDEX idx_links_fetched_retry_at ON links(fetched_retry_at) WHERE fetched_retry_at IS NOT NULL;
CREATE INDEX idx_links_image_filename_pattern ON links(image_filename text_pattern_ops) WHERE image_filename IS NOT NULL;
CREATE INDEX idx_links_search ON links USING GIN (search_index);
CREATE INDEX idx_links_tags ON links USING GIN (tags);

CREATE TABLE links_to_collections (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    link_id TEXT REFERENCES links ON DELETE CASCADE ON UPDATE CASCADE,
    collection_id TEXT REFERENCES collections ON DELETE CASCADE ON UPDATE CASCADE,
    user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE UNIQUE INDEX idx_links_to_collections ON links_to_collections(link_id, collection_id);
CREATE INDEX idx_links_to_collections_collection_id_created_at ON links_to_collections(collection_id, created_at);
CREATE INDEX idx_links_to_collections_created_at ON links_to_collections(created_at);
CREATE INDEX idx_links_to_collections_user_id ON links_to_collections(user_id) WHERE user_id IS NOT NULL;

CREATE TABLE url_statuses (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,

    user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
    url_hash TEXT NOT NULL,

    read_at TIMESTAMPTZ DEFAULT NULL,
    read_later_at TIMESTAMPTZ DEFAULT NULL,
    dismissed_at TIMESTAMPTZ DEFAULT NULL
);

CREATE UNIQUE INDEX idx_url_statuses_user_id_url_hash ON url_statuses(user_id, url_hash);
CREATE INDEX idx_url_statuses_user_id_read_at ON url_statuses(user_id, read_at DESC) WHERE read_at IS NOT NULL;
CREATE INDEX idx_url_statuses_user_id_read_later_at ON url_statuses(user_id, read_later_at DESC) WHERE read_later_at IS NOT NULL;

CREATE TABLE followed_collections (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    time_filter TEXT NOT NULL DEFAULT 'normal',
    name TEXT NOT NULL DEFAULT '',
    image_filename TEXT,
    user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE,
    owner_id TEXT NOT NULL REFERENCES owners ON DELETE CASCADE ON UPDATE CASCADE,
    collection_id TEXT REFERENCES collections ON DELETE CASCADE ON UPDATE CASCADE,

    CONSTRAINT followed_collections_owner_id_system_check CHECK (owner_id <> 'system')
);

CREATE UNIQUE INDEX idx_followed_collections_owner_id_collection_id ON followed_collections(owner_id, collection_id);
CREATE INDEX idx_followed_collections_user_id ON followed_collections(user_id);
CREATE INDEX idx_followed_collections_image_filename_pattern ON followed_collections(image_filename text_pattern_ops) WHERE image_filename IS NOT NULL;

CREATE TABLE streams (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,

    name TEXT NOT NULL,
    description TEXT NOT NULL DEFAULT '',
    is_public BOOLEAN NOT NULL DEFAULT false,
    display_unread_in_sidenav BOOLEAN NOT NULL DEFAULT true,
    image_filename TEXT,

    user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE,
    owner_id TEXT NOT NULL REFERENCES owners ON DELETE CASCADE ON UPDATE CASCADE,

    open_invitation_token TEXT,

    CONSTRAINT streams_owner_id_system_check CHECK (owner_id <> 'system')
);

CREATE INDEX idx_streams_user_id ON streams(user_id);
CREATE INDEX idx_streams_owner_id ON streams(owner_id);
CREATE INDEX idx_streams_image_filename_pattern ON streams(image_filename text_pattern_ops) WHERE image_filename IS NOT NULL;
CREATE UNIQUE INDEX idx_streams_open_invitation_token ON streams(open_invitation_token) WHERE open_invitation_token IS NOT NULL;

CREATE TABLE streams_to_follows (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    stream_id TEXT REFERENCES streams ON DELETE CASCADE ON UPDATE CASCADE,
    follow_id BIGINT REFERENCES followed_collections ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX idx_streams_to_follows ON streams_to_follows(stream_id, follow_id);
CREATE INDEX idx_streams_to_follows_follow_id ON streams_to_follows(follow_id);

CREATE TABLE views (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,

    name TEXT NOT NULL,
    parameters JSON NOT NULL,
    is_default BOOLEAN NOT NULL DEFAULT false,

    user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE,
    stream_id TEXT REFERENCES streams ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX idx_views_user_id ON views(user_id);
CREATE INDEX idx_views_stream_id ON views(stream_id) WHERE stream_id IS NOT NULL;
CREATE UNIQUE INDEX idx_views_default ON views(stream_id) WHERE is_default;

CREATE TABLE stream_shares (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,

    user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE,
    stream_id TEXT NOT NULL REFERENCES streams ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX idx_stream_shares ON stream_shares(user_id, stream_id);
CREATE INDEX idx_stream_shares_stream_id ON stream_shares(stream_id);

CREATE TABLE collection_shares (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    type TEXT NOT NULL,
    user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE,
    collection_id TEXT NOT NULL REFERENCES collections ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX idx_collection_shares ON collection_shares(user_id, collection_id);
CREATE INDEX idx_collection_shares_collection_id ON collection_shares(collection_id);

CREATE TABLE invitations (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    token TEXT NOT NULL REFERENCES tokens ON DELETE CASCADE ON UPDATE CASCADE,
    email TEXT NOT NULL,
    user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE,
    collection_id TEXT REFERENCES collections ON DELETE CASCADE ON UPDATE CASCADE,
    stream_id TEXT REFERENCES streams ON DELETE CASCADE ON UPDATE CASCADE,
    organisation_id TEXT REFERENCES organisations ON DELETE CASCADE ON UPDATE CASCADE,

    CONSTRAINT invitations_resource_check CHECK (num_nonnulls(collection_id, stream_id, organisation_id) = 1)
);

CREATE UNIQUE INDEX idx_invitations_token ON invitations(token);
CREATE INDEX idx_invitations_email ON invitations(email);
CREATE INDEX idx_invitations_user_id ON invitations(user_id);
CREATE INDEX idx_invitations_collection_id ON invitations(collection_id) WHERE collection_id IS NOT NULL;
CREATE INDEX idx_invitations_stream_id ON invitations(stream_id) WHERE stream_id IS NOT NULL;
CREATE INDEX idx_invitations_organisation_id ON invitations(organisation_id) WHERE organisation_id IS NOT NULL;

CREATE TABLE sent_emails (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    type TEXT NOT NULL,
    user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX idx_sent_emails_user_id_type_created_at ON sent_emails(user_id, type, created_at);

CREATE TABLE failed_logins (
    id BIGSERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX idx_failed_logins_user_id_created_at ON failed_logins(user_id, created_at);

CREATE TABLE notes (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    featured_at TIMESTAMPTZ,
    content TEXT NOT NULL,
    link_id TEXT REFERENCES links ON DELETE CASCADE ON UPDATE CASCADE,
    user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE,

    search_index TSVECTOR GENERATED ALWAYS AS (to_tsvector('french', content)) STORED
);

CREATE INDEX idx_notes_link_id ON notes(link_id);
CREATE INDEX idx_notes_user_id ON notes(user_id) WHERE user_id IS NOT NULL;
CREATE INDEX idx_notes_search ON notes USING GIN (search_index);

CREATE TABLE topics (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,
    label TEXT NOT NULL
);

CREATE TABLE collections_to_topics (
    id SERIAL PRIMARY KEY,
    collection_id TEXT REFERENCES collections ON DELETE CASCADE ON UPDATE CASCADE,
    topic_id TEXT REFERENCES topics ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX idx_collections_to_topics ON collections_to_topics(collection_id, topic_id);
CREATE INDEX idx_collections_to_topics_topic_id ON collections_to_topics(topic_id);

CREATE TABLE mastodon_servers (
    id SERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,

    host TEXT NOT NULL,
    client_id TEXT NOT NULL,
    client_secret TEXT NOT NULL,

    statuses_max_characters INT NOT NULL DEFAULT 500
);

CREATE TABLE mastodon_accounts (
    id SERIAL PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,

    username TEXT NOT NULL,
    access_token TEXT NOT NULL,
    access_token_invalidated_at TIMESTAMPTZ,
    options JSON NOT NULL,

    mastodon_server_id INT NOT NULL REFERENCES mastodon_servers ON DELETE CASCADE ON UPDATE CASCADE,
    user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE mastodon_statuses (
    id TEXT PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL,

    content TEXT NOT NULL,
    status_id TEXT NOT NULL,
    posted_at TIMESTAMPTZ,

    mastodon_account_id INT REFERENCES mastodon_accounts ON DELETE CASCADE ON UPDATE CASCADE,
    reply_to_id TEXT REFERENCES mastodon_statuses ON DELETE CASCADE ON UPDATE CASCADE,
    link_id TEXT REFERENCES links ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX idx_mastodon_statuses_posted_at ON mastodon_statuses(posted_at) WHERE posted_at IS NULL;
CREATE INDEX idx_mastodon_statuses_mastodon_account_id ON mastodon_statuses(mastodon_account_id);
CREATE INDEX idx_mastodon_statuses_reply_to_id ON mastodon_statuses(reply_to_id);
CREATE INDEX idx_mastodon_statuses_link_id ON mastodon_statuses(link_id);
