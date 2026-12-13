
// ============================================
// CAREER TRANSFERS - Initialization
// ============================================

const transferFeedback = document.getElementById(
    'transfer-feedback'
);

const transferToken = window.careerTransferConfig.csrfToken;

// ============================================
// CAREER TRANSFERS - Send Request
// ============================================

async function sendTransferRequest(url, payload) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            csrf_token: transferToken,
            ...payload
        })
    });

    const result = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(
            result.message || 'Transfer operation failed.'
        );
    }

    return result;
}

// ============================================
// CAREER TRANSFERS - Button Handling
// ============================================

document.addEventListener('click', async (event) => {
    const button = event.target.closest(
        '.transfer-request, .transfer-action'
    );

    if (!button || button.disabled) return;

    const isRequest = button.classList.contains(
        'transfer-request'
    );

    const decision = button.dataset.decision;

    const confirmed = isRequest
        ? confirm(
            'Request the only transfer offer for this player this season?'
        )
        : confirm(
            decision === 'accept'
                ? 'Accept this offer and permanently sell the player?'
                : 'Reject this offer? No second offer will be available this season.'
        );

    if (!confirmed) return;

    button.disabled = true;
    transferFeedback.textContent = 'Processing...';

    try {
        if (isRequest) {

            await sendTransferRequest(
                'request_transfer.php',
                {
                    player_id: Number(button.dataset.playerId)
                }
            );

        } else {

            await sendTransferRequest(
                'decide_transfer.php',
                {
                    offer_id: Number(button.dataset.offerId),
                    decision
                }
            );
        }

        // Reload to read the saved state from the database.
        window.location.reload();

    } catch (error) {
        transferFeedback.textContent = error.message;
        button.disabled = false;
    }
});
