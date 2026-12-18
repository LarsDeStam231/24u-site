<script setup>
import PageHeading from '../components/layout/PageHeading.vue';
import StudentsSection from '../components/home/StudentsSection.vue';

defineProps({
    event: { type: Object, required: true },
    page: { type: Object, required: true },
    links: { type: Object, required: true },
});
</script>

<template>
    <div class="participants-page">
        <PageHeading :page="page" :event="event" />
        <div class="page-container">
            <StudentsSection :students="page.students" :ranking="page.studentRanking" :themes="event.studentPageThemes" :goal-cents="event.studentFundraising.goalCents" :endpoint="links.students" :ranking-endpoint="links.studentRanking" :donations-closed="event.donationsClosed" />
        </div>
    </div>
</template>
