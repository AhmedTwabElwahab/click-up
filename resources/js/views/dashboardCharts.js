let chartJsPromise = null;

async function loadChartJs() {
    chartJsPromise ??= import('chart.js/auto').then((mod) => mod.default || mod.Chart);
    return chartJsPromise;
}

export function destroyWidgetChart(instance) {
    if (instance && typeof instance.destroy === 'function') {
        try {
            instance.destroy();
        } catch {
            // Safe teardown
        }
    }
}

export async function renderWidgetChart(canvasEl, widget) {
    if (!canvasEl || !widget?.data) return null;

    const Chart = await loadChartJs();
    const data = widget.data;
    const labels = Array.isArray(data.labels) ? data.labels : [];

    if (labels.length === 0) {
        return null;
    }

    const baseFont = {
        family: 'Inter, system-ui, -apple-system, sans-serif',
        size: 11,
    };

    if (widget.type === 'tasks_by_status_pie') {
        return new Chart(canvasEl, {
            type: 'doughnut',
            data: {
                labels,
                datasets: [{
                    data: data.values || [],
                    backgroundColor: data.colors || ['#4F46E5', '#10B981', '#94A3B8', '#F59E0B'],
                    borderWidth: 2,
                    borderColor: '#FFFFFF',
                    hoverOffset: 6,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '64%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            boxWidth: 10,
                            boxHeight: 10,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            padding: 14,
                            color: '#475569',
                            font: baseFont,
                        },
                    },
                    tooltip: {
                        backgroundColor: '#0F172A',
                        padding: 10,
                        cornerRadius: 8,
                    },
                },
            },
        });
    }

    if (widget.type === 'workload_by_assignee_bar') {
        return new Chart(canvasEl, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Active Tasks',
                        data: data.active_values || [],
                        backgroundColor: '#4F46E5',
                        borderRadius: 6,
                        maxBarThickness: 36,
                    },
                    {
                        label: 'Completed',
                        data: data.closed_values || [],
                        backgroundColor: '#10B981',
                        borderRadius: 6,
                        maxBarThickness: 36,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            boxWidth: 10,
                            boxHeight: 10,
                            usePointStyle: true,
                            color: '#475569',
                            font: baseFont,
                        },
                    },
                    tooltip: {
                        backgroundColor: '#0F172A',
                        padding: 10,
                        cornerRadius: 8,
                    },
                },
                scales: {
                    x: {
                        stacked: true,
                        grid: { display: false },
                        ticks: { color: '#64748B', font: baseFont },
                    },
                    y: {
                        stacked: true,
                        beginAtZero: true,
                        grid: { color: '#F1F5F9' },
                        ticks: { precision: 0, color: '#64748B', font: baseFont },
                    },
                },
            },
        });
    }

    if (widget.type === 'overdue_tasks_bar') {
        return new Chart(canvasEl, {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label: 'Overdue Tasks',
                    data: data.values || [],
                    backgroundColor: data.colors || '#EF4444',
                    borderRadius: 6,
                    maxBarThickness: 40,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#0F172A',
                        padding: 10,
                        cornerRadius: 8,
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: '#64748B', font: baseFont },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#F1F5F9' },
                        ticks: { precision: 0, color: '#64748B', font: baseFont },
                    },
                },
            },
        });
    }

    if (widget.type === 'time_tracked_summary') {
        return new Chart(canvasEl, {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label: 'Hours Tracked',
                    data: data.values || [],
                    backgroundColor: '#4F46E5',
                    borderRadius: 6,
                    maxBarThickness: 32,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#0F172A',
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: (ctx) => `${ctx.parsed.y ?? 0} hrs`,
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: '#64748B', font: baseFont },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#F1F5F9' },
                        ticks: { color: '#64748B', font: baseFont },
                    },
                },
            },
        });
    }

    if (widget.type === 'budget_custom_field_sum') {
        return new Chart(canvasEl, {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label: data.field_name || 'Total',
                    data: data.values || [],
                    backgroundColor: '#4F46E5',
                    borderRadius: 6,
                    maxBarThickness: 36,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#0F172A',
                        padding: 10,
                        cornerRadius: 8,
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: '#64748B', font: baseFont },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#F1F5F9' },
                        ticks: { color: '#64748B', font: baseFont },
                    },
                },
            },
        });
    }

    return null;
}
