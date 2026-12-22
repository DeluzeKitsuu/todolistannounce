import React, { useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faBullhorn,
    faPlus,
    faEdit,
    faTrash,
    faTimes,
    faInfoCircle,
    faExclamationTriangle,
    faCheckCircle,
} from '@fortawesome/free-solid-svg-icons';
import http from '@/api/http';
import AnnouncementAdminModal from './AnnouncementAdminModal';

export interface AnnouncementItem {
    id: number;
    title: string;
    message: string;
    severity: 'info' | 'warning' | 'danger' | 'success';
    is_active: boolean | number;
    is_dismissible: boolean | number;
    expires_at: string | null;
    author_name?: string;
    created_at: string;
    updated_at: string;
}

interface Props {
    announcements: AnnouncementItem[];
    isAdmin: boolean;
    onRefresh: () => void;
}

const SEVERITY_STYLES: Record<
    AnnouncementItem['severity'],
    { border: string; badge: string; icon: any; iconColor: string }
> = {
    info: {
        border: 'border-l-4 border-l-cyan-500',
        badge: 'bg-cyan-500 bg-opacity-15 text-cyan-300 border-cyan-500',
        icon: faInfoCircle,
        iconColor: 'text-cyan-400',
    },
    success: {
        border: 'border-l-4 border-l-emerald-500',
        badge: 'bg-emerald-500 bg-opacity-15 text-emerald-300 border-emerald-500',
        icon: faCheckCircle,
        iconColor: 'text-emerald-400',
    },
    warning: {
        border: 'border-l-4 border-l-amber-500',
        badge: 'bg-amber-500 bg-opacity-15 text-amber-300 border-amber-500',
        icon: faExclamationTriangle,
        iconColor: 'text-amber-400',
    },
    danger: {
        border: 'border-l-4 border-l-red-500',
        badge: 'bg-red-500 bg-opacity-15 text-red-300 border-red-500',
        icon: faBullhorn,
        iconColor: 'text-red-400',
    },
};

export default ({ announcements, isAdmin, onRefresh }: Props) => {
    const [dismissedKeys, setDismissedKeys] = useState<string[]>(() => {
        try {
            return JSON.parse(localStorage.getItem('sylux_dismissed_announcements') || '[]');
        } catch {
            return [];
        }
    });

    const [modalOpen, setModalOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<AnnouncementItem | null>(null);

    const handleDismiss = (item: AnnouncementItem) => {
        const key = `${item.id}_${item.updated_at}`;
        const updated = [...dismissedKeys, key];
        setDismissedKeys(updated);
        localStorage.setItem('sylux_dismissed_announcements', JSON.stringify(updated));
    };

    const handleDelete = async (id: number) => {
        if (!window.confirm('Delete this announcement permanently?')) return;
        try {
            await http.delete(`/api/client/extensions/todolistannounce/announcements/${id}`);
            onRefresh();
        } catch (err) {
            console.error('Failed to delete announcement:', err);
        }
    };

    const visibleItems = announcements.filter((item) => {
        if (isAdmin) return true; // Admins always see all announcements for management
        const key = `${item.id}_${item.updated_at}`;
        return !dismissedKeys.includes(key);
    });

    if (visibleItems.length === 0 && !isAdmin) {
        return null;
    }

    return (
        <div className="space-y-2.5">
            {/* Admin Toolbar for creating new announcements */}
            {isAdmin && (
                <div className="flex items-center justify-between px-4 py-2 rounded bg-neutral-800 border border-neutral-700">
                    <div className="flex items-center space-x-2 text-xs text-neutral-300">
                        <FontAwesomeIcon icon={faBullhorn} className="text-cyan-400" />
                        <span className="font-semibold tracking-wide uppercase">
                            Panel Announcements ({announcements.length})
                        </span>
                    </div>
                    <button
                        type="button"
                        onClick={() => {
                            setEditingItem(null);
                            setModalOpen(true);
                        }}
                        className="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-semibold transition"
                    >
                        <FontAwesomeIcon icon={faPlus} />
                        <span>New Announcement</span>
                    </button>
                </div>
            )}

            {/* Announcement Banner List */}
            {visibleItems.map((item) => {
                const style = SEVERITY_STYLES[item.severity] || SEVERITY_STYLES.info;
                const inactive = !Boolean(item.is_active);

                return (
                    <div
                        key={item.id}
                        className={`flex items-start justify-between p-4 rounded bg-neutral-800 border border-neutral-700 shadow-sm ${style.border} ${
                            inactive ? 'opacity-60' : ''
                        }`}
                    >
                        <div className="flex items-start space-x-3.5 pr-4">
                            <div className={`mt-0.5 text-base ${style.iconColor}`}>
                                <FontAwesomeIcon icon={style.icon} />
                            </div>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h4 className="text-sm font-semibold text-neutral-100">
                                        {item.title}
                                    </h4>
                                    {inactive && (
                                        <span className="px-2 py-0.5 text-[10px] uppercase font-bold rounded bg-neutral-700 text-neutral-300">
                                            Inactive (Draft)
                                        </span>
                                    )}
                                </div>
                                <p className="mt-1 text-xs text-neutral-300 whitespace-pre-line leading-relaxed">
                                    {item.message}
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center space-x-2 shrink-0">
                            {isAdmin && (
                                <>
                                    <button
                                        type="button"
                                        title="Edit Announcement"
                                        onClick={() => {
                                            setEditingItem(item);
                                            setModalOpen(true);
                                        }}
                                        className="p-1.5 rounded bg-neutral-700 hover:bg-neutral-600 text-neutral-200 text-xs transition"
                                    >
                                        <FontAwesomeIcon icon={faEdit} />
                                    </button>
                                    <button
                                        type="button"
                                        title="Delete Announcement"
                                        onClick={() => handleDelete(item.id)}
                                        className="p-1.5 rounded bg-neutral-700 hover:bg-red-600 text-neutral-200 hover:text-white text-xs transition"
                                    >
                                        <FontAwesomeIcon icon={faTrash} />
                                    </button>
                                </>
                            )}

                            {!isAdmin && Boolean(item.is_dismissible) && (
                                <button
                                    type="button"
                                    title="Dismiss Announcement"
                                    onClick={() => handleDismiss(item)}
                                    className="p-1 text-neutral-400 hover:text-neutral-200 transition"
                                >
                                    <FontAwesomeIcon icon={faTimes} />
                                </button>
                            )}
                        </div>
                    </div>
                );
            })}

            {isAdmin && (
                <AnnouncementAdminModal
                    isOpen={modalOpen}
                    editingItem={editingItem}
                    onClose={() => setModalOpen(false)}
                    onSaved={onRefresh}
                />
            )}
        </div>
    );
};