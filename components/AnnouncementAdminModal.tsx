import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faTimes, faBullhorn } from '@fortawesome/free-solid-svg-icons';
import http from '@/api/http';
import { AnnouncementItem } from './AnnouncementBanner';

interface Props {
    isOpen: boolean;
    editingItem: AnnouncementItem | null;
    onClose: () => void;
    onSaved: () => void;
}

export default ({ isOpen, editingItem, onClose, onSaved }: Props) => {
    const [title, setTitle] = useState('');
    const [message, setMessage] = useState('');
    const [severity, setSeverity] = useState<'info' | 'warning' | 'danger' | 'success'>('info');
    const [isActive, setIsActive] = useState(true);
    const [isDismissible, setIsDismissible] = useState(true);
    const [expiresAt, setExpiresAt] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState<string | null>(null);

    useEffect(() => {
        if (editingItem) {
            setTitle(editingItem.title);
            setMessage(editingItem.message);
            setSeverity(editingItem.severity);
            setIsActive(Boolean(editingItem.is_active));
            setIsDismissible(Boolean(editingItem.is_dismissible));
            setExpiresAt(
                editingItem.expires_at
                    ? editingItem.expires_at.replace(' ', 'T').slice(0, 16)
                    : ''
            );
        } else {
            setTitle('');
            setMessage('');
            setSeverity('info');
            setIsActive(true);
            setIsDismissible(true);
            setExpiresAt('');
        }
        setErrorMsg(null);
    }, [editingItem, isOpen]);

    if (!isOpen) return null;

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!title.trim() || !message.trim()) return;

        setSubmitting(true);
        setErrorMsg(null);

        const payload = {
            title: title.trim(),
            message: message.trim(),
            severity,
            is_active: isActive,
            is_dismissible: isDismissible,
            expires_at: expiresAt || null,
        };

        try {
            if (editingItem) {
                await http.put(
                    `/api/client/extensions/todolistannounce/announcements/${editingItem.id}`,
                    payload
                );
            } else {
                await http.post('/api/client/extensions/todolistannounce/announcements', payload);
            }
            onSaved();
            onClose();
        } catch (err: any) {
            setErrorMsg(
                err?.response?.data?.message ||
                err?.response?.data?.error ||
                'An error occurred while saving the announcement.'
            );
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-70 px-4">
            <div className="w-full max-w-lg rounded-lg bg-neutral-800 border border-neutral-700 shadow-2xl overflow-hidden">
                <div className="flex items-center justify-between px-5 py-3.5 bg-neutral-900 border-b border-neutral-700">
                    <div className="flex items-center space-x-2 text-neutral-100 font-semibold text-sm">
                        <FontAwesomeIcon icon={faBullhorn} className="text-cyan-400" />
                        <span>{editingItem ? 'Edit Panel Announcement' : 'Create New Announcement'}</span>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="text-neutral-400 hover:text-neutral-200 transition"
                    >
                        <FontAwesomeIcon icon={faTimes} />
                    </button>
                </div>

                <form onSubmit={handleSubmit} className="p-5 space-y-4 text-sm">
                    {errorMsg && (
                        <div className="p-3 rounded bg-red-900 bg-opacity-40 border border-red-700 text-red-200 text-xs">
                            {errorMsg}
                        </div>
                    )}

                    <div>
                        <label className="block text-xs font-medium text-neutral-300 mb-1">
                            Announcement Title
                        </label>
                        <input
                            type="text"
                            required
                            maxLength={150}
                            value={title}
                            onChange={(e) => setTitle(e.target.value)}
                            placeholder="e.g., Scheduled Maintenance on Node1 Tonight"
                            className="w-full rounded bg-neutral-900 border border-neutral-700 px-3 py-2 text-neutral-100 focus:outline-none focus:border-cyan-500"
                        />
                    </div>

                    <div>
                        <label className="block text-xs font-medium text-neutral-300 mb-1">
                            Message
                        </label>
                        <textarea
                            required
                            rows={3}
                            maxLength={2000}
                            value={message}
                            onChange={(e) => setMessage(e.target.value)}
                            placeholder="Write detailed information for all panel users..."
                            className="w-full rounded bg-neutral-900 border border-neutral-700 px-3 py-2 text-neutral-100 focus:outline-none focus:border-cyan-500"
                        />
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label className="block text-xs font-medium text-neutral-300 mb-1">
                                Banner Severity
                            </label>
                            <select
                                value={severity}
                                onChange={(e) => setSeverity(e.target.value as any)}
                                className="w-full rounded bg-neutral-900 border border-neutral-700 px-3 py-2 text-neutral-100 focus:outline-none focus:border-cyan-500"
                            >
                                <option value="info">Info (Blue / Cyan)</option>
                                <option value="success">Success (Green)</option>
                                <option value="warning">Warning (Yellow / Amber)</option>
                                <option value="danger">Danger / Urgent (Red)</option>
                            </select>
                        </div>

                        <div>
                            <label className="block text-xs font-medium text-neutral-300 mb-1">
                                Expires At (Optional)
                            </label>
                            <input
                                type="datetime-local"
                                value={expiresAt}
                                onChange={(e) => setExpiresAt(e.target.value)}
                                className="w-full rounded bg-neutral-900 border border-neutral-700 px-3 py-2 text-neutral-100 focus:outline-none focus:border-cyan-500"
                            />
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-5 pt-1">
                        <label className="inline-flex items-center space-x-2 text-xs text-neutral-300 cursor-pointer">
                            <input
                                type="checkbox"
                                checked={isActive}
                                onChange={(e) => setIsActive(e.target.checked)}
                                className="rounded bg-neutral-900 border-neutral-600 text-cyan-500 focus:ring-0"
                            />
                            <span>Active on Dashboard</span>
                        </label>

                        <label className="inline-flex items-center space-x-2 text-xs text-neutral-300 cursor-pointer">
                            <input
                                type="checkbox"
                                checked={isDismissible}
                                onChange={(e) => setIsDismissible(e.target.checked)}
                                className="rounded bg-neutral-900 border-neutral-600 text-cyan-500 focus:ring-0"
                            />
                            <span>Allow users to dismiss banner</span>
                        </label>
                    </div>

                    <div className="flex justify-end space-x-2 pt-3 border-t border-neutral-700">
                        <button
                            type="button"
                            onClick={onClose}
                            className="px-4 py-2 rounded bg-neutral-700 hover:bg-neutral-600 text-neutral-200 text-xs font-medium transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={submitting}
                            className="px-4 py-2 rounded bg-cyan-600 hover:bg-cyan-500 disabled:opacity-50 text-white text-xs font-semibold transition"
                        >
                            {submitting ? 'Saving...' : 'Save Announcement'}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
};