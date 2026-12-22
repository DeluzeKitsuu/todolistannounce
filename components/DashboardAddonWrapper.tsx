import React, { useCallback, useEffect, useState } from 'react';
import { useStoreState } from 'easy-peasy';
import http from '@/api/http';
import AnnouncementBanner, { AnnouncementItem } from './AnnouncementBanner';
import UserTodoWidget, { TodoItem, DiscordStatus } from './UserTodoWidget';

export default () => {
    const isAdmin = useStoreState((state: any) => Boolean(state.user.data?.rootAdmin));
    const [announcements, setAnnouncements] = useState<AnnouncementItem[]>([]);
    const [todos, setTodos] = useState<TodoItem[]>([]);
    const [discordStatus, setDiscordStatus] = useState<DiscordStatus | null>(null);
    const [oauthBanner, setOauthBanner] = useState<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);
    const [loading, setLoading] = useState<boolean>(true);

    const fetchAll = useCallback(async () => {
        try {
            const annUrl = isAdmin
                ? '/api/client/extensions/todolistannounce/announcements?all=1'
                : '/api/client/extensions/todolistannounce/announcements';

            const [annRes, todoRes, discordRes] = await Promise.all([
                http.get(annUrl),
                http.get('/api/client/extensions/todolistannounce/todos'),
                http.get('/api/client/extensions/todolistannounce/discord/status'),
            ]);

            setAnnouncements(annRes.data?.data || []);
            setTodos(todoRes.data?.data || []);
            setDiscordStatus(discordRes.data?.data || null);
        } catch (error) {
            console.error('[TodolistAnnounce] Failed to load dashboard data:', error);
        } finally {
            setLoading(false);
        }
    }, [isAdmin]);

    // Handle Discord OAuth2 redirect (?code=...&state=...)
    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        const code = params.get('code');
        const state = params.get('state');

        if (code && state) {
            window.history.replaceState({}, document.title, window.location.pathname);
            http.post('/api/client/extensions/todolistannounce/discord/callback', { code, state })
                .then((res) => {
                    if (res.data?.dm_warning) {
                        setOauthBanner({
                            type: 'warning',
                            text: `Discord connected, but DM test failed: ${res.data.dm_warning}`,
                        });
                    } else {
                        setOauthBanner({
                            type: 'success',
                            text: 'Discord connected! Check your Discord DMs for a confirmation message.',
                        });
                    }
                    fetchAll();
                })
                .catch((err) => {
                    setOauthBanner({
                        type: 'error',
                        text: err?.response?.data?.error || 'Failed to connect Discord account.',
                    });
                    fetchAll();
                });
        } else {
            fetchAll();
        }
    }, [fetchAll]);

    if (loading) {
        return null;
    }

    return (
        <div className="w-full mb-5 space-y-3">
            {oauthBanner && (
                <div
                    className={`flex items-center justify-between px-4 py-3 rounded border text-xs ${
                        oauthBanner.type === 'success'
                            ? 'bg-emerald-900 bg-opacity-40 border-emerald-700 text-emerald-200'
                            : oauthBanner.type === 'warning'
                            ? 'bg-amber-900 bg-opacity-40 border-amber-700 text-amber-200'
                            : 'bg-red-900 bg-opacity-40 border-red-700 text-red-200'
                    }`}
                >
                    <span>{oauthBanner.text}</span>
                    <button
                        type="button"
                        onClick={() => setOauthBanner(null)}
                        className="ml-4 font-bold opacity-75 hover:opacity-100"
                    >
                        ✕
                    </button>
                </div>
            )}

            <AnnouncementBanner
                announcements={announcements}
                isAdmin={isAdmin}
                onRefresh={fetchAll}
            />
            <UserTodoWidget
                todos={todos}
                setTodos={setTodos}
                discordStatus={discordStatus}
                onRefresh={fetchAll}
            />
        </div>
    );
};