import React, { useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faTasks,
    faPlus,
    faTrash,
    faCheck,
    faChevronDown,
    faChevronUp,
    faClock,
    faPaperPlane,
    faUnlink,
    faLink,
} from '@fortawesome/free-solid-svg-icons';
import http from '@/api/http';

export interface TodoItem {
    id: number;
    user_id: number;
    title: string;
    priority: 'low' | 'medium' | 'high';
    is_completed: boolean | number;
    due_date: string | null;
    created_at: string;
}

export interface DiscordStatus {
    bot_configured: boolean;
    invite_url: string | null;
    connected: boolean;
    connection: {
        discord_id: string;
        discord_username: string;
        discord_avatar: string | null;
        connected_at: string;
    } | null;
}

interface Props {
    todos: TodoItem[];
    setTodos: React.Dispatch<React.SetStateAction<TodoItem[]>>;
    discordStatus: DiscordStatus | null;
    onRefresh: () => void;
}

const PRIORITY_BADGE: Record<TodoItem['priority'], { label: string; cls: string }> = {
    high: {
        label: 'High',
        cls: 'bg-red-500 bg-opacity-20 text-red-300 border border-red-500 border-opacity-40',
    },
    medium: {
        label: 'Medium',
        cls: 'bg-amber-500 bg-opacity-20 text-amber-300 border border-amber-500 border-opacity-40',
    },
    low: {
        label: 'Low',
        cls: 'bg-emerald-500 bg-opacity-20 text-emerald-300 border border-emerald-500 border-opacity-40',
    },
};

function formatCountdown(dueDateStr: string | null): { label: string; urgent: boolean } | null {
    if (!dueDateStr) return null;
    const dueMs = new Date(dueDateStr.replace(' ', 'T')).getTime();
    const diffMs = dueMs - Date.now();
    if (isNaN(dueMs)) return null;

    if (diffMs <= 0) {
        return { label: 'Expiring soon', urgent: true };
    }

    const days = Math.ceil(diffMs / (1000 * 60 * 60 * 24));
    if (days === 1) {
        return { label: 'Auto-deletes in 1d', urgent: true };
    }
    if (days <= 3) {
        return { label: `Auto-deletes in ${days}d`, urgent: true };
    }
    return { label: `Auto-deletes in ${days}d`, urgent: false };
}

export default ({ todos, setTodos, discordStatus, onRefresh }: Props) => {
    const [collapsed, setCollapsed] = useState<boolean>(() => {
        return localStorage.getItem('sylux_todo_collapsed') === '1';
    });
    const [newTitle, setNewTitle] = useState('');
    const [newPriority, setNewPriority] = useState<'low' | 'medium' | 'high'>('medium');
    const [newDueDate, setNewDueDate] = useState('');
    const [filter, setFilter] = useState<'all' | 'active' | 'done'>('all');
    const [submitting, setSubmitting] = useState(false);
    const [discordBusy, setDiscordBusy] = useState(false);
    const [discordFeedback, setDiscordFeedback] = useState<string | null>(null);

    const toggleCollapse = () => {
        const next = !collapsed;
        setCollapsed(next);
        localStorage.setItem('sylux_todo_collapsed', next ? '1' : '0');
    };

    const handleConnectDiscord = async () => {
        setDiscordBusy(true);
        setDiscordFeedback(null);
        try {
            const res = await http.get('/api/client/extensions/todolistannounce/discord/auth-url');
            if (res.data?.url) {
                window.location.href = res.data.url;
            }
        } catch (err: any) {
            setDiscordFeedback(err?.response?.data?.error || 'Unable to start Discord connection.');
            setDiscordBusy(false);
        }
    };

    const handleTestDm = async () => {
        setDiscordBusy(true);
        setDiscordFeedback(null);
        try {
            await http.post('/api/client/extensions/todolistannounce/discord/test-dm');
            setDiscordFeedback('Test DM sent! Check your Discord messages.');
        } catch (err: any) {
            setDiscordFeedback(err?.response?.data?.error || 'Failed to send test DM.');
        } finally {
            setDiscordBusy(false);
        }
    };

    const handleDisconnectDiscord = async () => {
        if (!window.confirm('Disconnect your Discord account from To-Do DM notifications?')) return;
        setDiscordBusy(true);
        try {
            await http.delete('/api/client/extensions/todolistannounce/discord/disconnect');
            setDiscordFeedback(null);
            onRefresh();
        } finally {
            setDiscordBusy(false);
        }
    };

    const handleAdd = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!newTitle.trim() || submitting) return;

        setSubmitting(true);
        try {
            const res = await http.post('/api/client/extensions/todolistannounce/todos', {
                title: newTitle.trim(),
                priority: newPriority,
                due_date: newDueDate || null,
            });
            if (res.data?.data) {
                setTodos((prev) => [res.data.data, ...prev]);
            } else {
                onRefresh();
            }
            setNewTitle('');
            setNewDueDate('');
        } catch (err) {
            console.error('Failed to add to-do item:', err);
        } finally {
            setSubmitting(false);
        }
    };

    const handleToggle = async (todo: TodoItem) => {
        setTodos((prev) =>
            prev.map((item) =>
                item.id === todo.id ? { ...item, is_completed: !item.is_completed } : item
            )
        );

        try {
            await http.patch(`/api/client/extensions/todolistannounce/todos/${todo.id}/toggle`);
        } catch (err) {
            console.error('Failed to toggle task status:', err);
            onRefresh();
        }
    };

    const handleDelete = async (id: number) => {
        setTodos((prev) => prev.filter((item) => item.id !== id));
        try {
            await http.delete(`/api/client/extensions/todolistannounce/todos/${id}`);
        } catch (err) {
            console.error('Failed to delete task:', err);
            onRefresh();
        }
    };

    const completedCount = todos.filter((t) => Boolean(t.is_completed)).length;
    const filteredTodos = todos.filter((t) => {
        const done = Boolean(t.is_completed);
        if (filter === 'active') return !done;
        if (filter === 'done') return done;
        return true;
    });

    return (
        <div className="rounded bg-neutral-800 border border-neutral-700 overflow-hidden shadow-sm">
            {/* Collapsible Header Bar */}
            <div
                onClick={toggleCollapse}
                className="flex items-center justify-between px-4 py-3 bg-neutral-800 hover:bg-neutral-750 cursor-pointer select-none"
            >
                <div className="flex items-center space-x-2.5">
                    <FontAwesomeIcon icon={faTasks} className="text-cyan-400 text-sm" />
                    <span className="text-sm font-semibold text-neutral-100">My To-Do List</span>
                    <span className="px-2 py-0.5 text-xs rounded-full bg-neutral-900 text-neutral-300 border border-neutral-700">
                        {completedCount}/{todos.length} Completed
                    </span>
                    {discordStatus?.connected && (
                        <span className="hidden sm:inline-flex items-center px-2 py-0.5 text-[11px] rounded-full bg-indigo-500 bg-opacity-20 text-indigo-300 border border-indigo-500 border-opacity-40">
                            Discord DM Active
                        </span>
                    )}
                </div>

                <button
                    type="button"
                    className="text-neutral-400 hover:text-neutral-200 text-xs flex items-center space-x-1"
                >
                    <span>{collapsed ? 'Expand' : 'Collapse'}</span>
                    <FontAwesomeIcon icon={collapsed ? faChevronDown : faChevronUp} />
                </button>
            </div>

            {/* Widget Body */}
            {!collapsed && (
                <div className="p-4 pt-3 border-t border-neutral-700 space-y-3">
                    {/* Discord DM Connection Bar */}
                    {discordStatus?.bot_configured && (
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-3 py-2.5 rounded bg-neutral-900 border border-neutral-700">
                            {discordStatus.connected && discordStatus.connection ? (
                                <>
                                    <div className="flex items-center space-x-2.5 text-xs">
                                        {discordStatus.connection.discord_avatar && (
                                            <img
                                                src={discordStatus.connection.discord_avatar}
                                                alt="Discord Avatar"
                                                className="w-5 h-5 rounded-full"
                                            />
                                        )}
                                        <span className="text-neutral-300">
                                            Discord DM linked to{' '}
                                            <strong className="text-indigo-300">
                                                @{discordStatus.connection.discord_username}
                                            </strong>
                                        </span>
                                    </div>
                                    <div className="flex items-center space-x-2">
                                        <button
                                            type="button"
                                            disabled={discordBusy}
                                            onClick={handleTestDm}
                                            className="inline-flex items-center space-x-1 px-2.5 py-1 rounded bg-neutral-800 hover:bg-neutral-700 text-neutral-200 border border-neutral-600 text-[11px] transition"
                                        >
                                            <FontAwesomeIcon icon={faPaperPlane} />
                                            <span>Test DM</span>
                                        </button>
                                        <button
                                            type="button"
                                            disabled={discordBusy}
                                            onClick={handleDisconnectDiscord}
                                            className="inline-flex items-center space-x-1 px-2.5 py-1 rounded bg-neutral-800 hover:bg-red-900 text-neutral-300 hover:text-red-200 border border-neutral-600 text-[11px] transition"
                                        >
                                            <FontAwesomeIcon icon={faUnlink} />
                                            <span>Disconnect</span>
                                        </button>
                                    </div>
                                </>
                            ) : (
                                <>
                                    <div className="text-xs text-neutral-300">
                                        Connect Discord to receive instant task DMs &amp; 3-day / 2-day / 1-day expiration reminders.
                                        {discordStatus.invite_url && (
                                            <>
                                                {' '}
                                                <a
                                                    href={discordStatus.invite_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="text-indigo-400 underline hover:text-indigo-300"
                                                >
                                                    Join Server
                                                </a>
                                            </>
                                        )}
                                    </div>
                                    <button
                                        type="button"
                                        disabled={discordBusy}
                                        onClick={handleConnectDiscord}
                                        className="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white text-xs font-semibold shrink-0 transition"
                                    >
                                        <FontAwesomeIcon icon={faLink} />
                                        <span>{discordBusy ? 'Redirecting...' : 'Connect Discord'}</span>
                                    </button>
                                </>
                            )}
                        </div>
                    )}

                    {discordFeedback && (
                        <div className="px-3 py-2 rounded bg-neutral-900 border border-indigo-700 text-indigo-200 text-xs">
                            {discordFeedback}
                        </div>
                    )}

                    {/* Quick Add Task Form with Optional Auto-Delete Due Date */}
                    <form onSubmit={handleAdd} className="flex flex-col lg:flex-row gap-2">
                        <input
                            type="text"
                            maxLength={255}
                            value={newTitle}
                            onChange={(e) => setNewTitle(e.target.value)}
                            placeholder="Add a personal task or server reminder..."
                            className="flex-1 rounded bg-neutral-900 border border-neutral-700 px-3 py-2 text-xs text-neutral-100 placeholder-neutral-500 focus:outline-none focus:border-cyan-500"
                        />
                        <div className="flex flex-wrap sm:flex-nowrap gap-2">
                            <input
                                type="datetime-local"
                                title="Optional auto-delete / due date (triggers 3d, 2d, 1d Discord DM reminders)"
                                value={newDueDate}
                                onChange={(e) => setNewDueDate(e.target.value)}
                                className="rounded bg-neutral-900 border border-neutral-700 px-2.5 py-2 text-xs text-neutral-200 focus:outline-none focus:border-cyan-500"
                            />
                            <select
                                value={newPriority}
                                onChange={(e) => setNewPriority(e.target.value as any)}
                                className="rounded bg-neutral-900 border border-neutral-700 px-2.5 py-2 text-xs text-neutral-200 focus:outline-none focus:border-cyan-500"
                            >
                                <option value="low">Low</option>
                                <option value="medium">Medium</option>
                                <option value="high">High</option>
                            </select>
                            <button
                                type="submit"
                                disabled={submitting || !newTitle.trim()}
                                className="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded bg-cyan-600 hover:bg-cyan-500 disabled:opacity-50 text-white text-xs font-semibold transition"
                            >
                                <FontAwesomeIcon icon={faPlus} />
                                <span>Add</span>
                            </button>
                        </div>
                    </form>

                    {/* Filter Tabs */}
                    {todos.length > 0 && (
                        <div className="flex items-center space-x-2 text-xs">
                            {(['all', 'active', 'done'] as const).map((tab) => (
                                <button
                                    key={tab}
                                    type="button"
                                    onClick={() => setFilter(tab)}
                                    className={`px-2.5 py-1 rounded transition ${
                                        filter === tab
                                            ? 'bg-neutral-700 text-neutral-100 font-semibold'
                                            : 'text-neutral-400 hover:text-neutral-200'
                                    }`}
                                >
                                    {tab === 'all'
                                        ? 'All'
                                        : tab === 'active'
                                        ? 'Pending'
                                        : 'Completed'}
                                </button>
                            ))}
                        </div>
                    )}

                    {/* To-Do Items List */}
                    {filteredTodos.length === 0 ? (
                        <p className="text-xs text-neutral-500 py-2 text-center">
                            No tasks in this category yet.
                        </p>
                    ) : (
                        <ul className="space-y-1.5 max-h-60 overflow-y-auto pr-1">
                            {filteredTodos.map((todo) => {
                                const done = Boolean(todo.is_completed);
                                const badge = PRIORITY_BADGE[todo.priority] || PRIORITY_BADGE.medium;
                                const countdown = formatCountdown(todo.due_date);

                                return (
                                    <li
                                        key={todo.id}
                                        className="flex items-center justify-between px-3 py-2 rounded bg-neutral-900 border border-neutral-700 hover:border-neutral-600 transition"
                                    >
                                        <div
                                            onClick={() => handleToggle(todo)}
                                            className="flex items-center space-x-3 cursor-pointer flex-1 min-w-0 pr-3"
                                        >
                                            <span
                                                className={`w-4 h-4 rounded flex items-center justify-center border text-[10px] shrink-0 transition ${
                                                    done
                                                        ? 'bg-cyan-600 border-cyan-500 text-white'
                                                        : 'border-neutral-500 bg-neutral-800'
                                                }`}
                                            >
                                                {done && <FontAwesomeIcon icon={faCheck} />}
                                            </span>
                                            <span
                                                className={`text-xs truncate ${
                                                    done
                                                        ? 'line-through text-neutral-500'
                                                        : 'text-neutral-200'
                                                }`}
                                            >
                                                {todo.title}
                                            </span>
                                        </div>

                                        <div className="flex items-center space-x-2 shrink-0">
                                            {countdown && (
                                                <span
                                                    className={`hidden sm:inline-flex items-center space-x-1 px-2 py-0.5 rounded text-[10px] font-medium ${
                                                        countdown.urgent
                                                            ? 'bg-red-500 bg-opacity-20 text-red-300 border border-red-500 border-opacity-40'
                                                            : 'bg-neutral-800 text-neutral-400 border border-neutral-700'
                                                    }`}
                                                >
                                                    <FontAwesomeIcon icon={faClock} />
                                                    <span>{countdown.label}</span>
                                                </span>
                                            )}
                                            <span
                                                className={`px-2 py-0.5 rounded text-[10px] font-medium ${badge.cls}`}
                                            >
                                                {badge.label}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => handleDelete(todo.id)}
                                                title="Delete task"
                                                className="text-neutral-500 hover:text-red-400 text-xs transition"
                                            >
                                                <FontAwesomeIcon icon={faTrash} />
                                            </button>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
};